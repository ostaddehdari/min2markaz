<?php

namespace Tests\Feature;

use App\Models\BranchIntegration;
use App\Models\CentreBranch;
use Illuminate\Support\Facades\DB;

class WordPressOperationsTest extends TelephoneBookingStage01Test
{
    public function test_centre_identity_and_nested_category_catalog_use_the_signed_centre(): void
    {
        [$centre,$branch,,$category,$topic,$counselor]=$this->fixture();
        $base='/api/v1/centres/'.$centre->id.'/telephone/admin';
        $this->signedGet($base.'/identity')->assertOk()
            ->assertJsonPath('name',$centre->name)
            ->assertJsonPath('booking_branch_id',$branch->id);
        $categories=$this->signedGet($base.'/catalog')->assertOk()
            ->assertJsonFragment(['id'=>$topic,'name'=>'خدمت تلفنی آزمون','telephone'=>true])->json('categories');
        $people=collect($categories)->firstWhere('id',$category)['topics'][0]['counselors'];
        $this->assertSame($counselor->id,$people[0]['id']);
        $this->assertSame($counselor->name,$people[0]['name']);
    }
    public function test_active_legacy_mapping_is_listed_even_without_a_public_profile(): void
    {
        [$centre,$branch,,$category,$topic,$counselor]=$this->fixture();
        DB::table('counselor_topics')->where('user_id',$counselor->id)->where('topic_id',$topic)
            ->update(['centre_id'=>null]);
        $counselor->staffProfile()->update(['is_public'=>false,'short_bio'=>'توضیح منتشرنشده']);
        $directory=$this->signedGet('/api/v1/centres/'.$centre->id.'/telephone/admin/catalog')->assertOk()->json('categories');
        $group=collect($directory)->firstWhere('id',$category);
        $this->assertNotNull($group);
        $this->assertSame($counselor->id,$group['topics'][0]['counselors'][0]['id']);
        $this->assertFalse($group['topics'][0]['counselors'][0]['profile_public']);
        $this->assertNull($group['topics'][0]['counselors'][0]['short_bio']);
        $this->signedGet('/api/v1/centres/'.$centre->id.'/telephone/counselors?branch_id='.$branch->id.'&topic_id='.$topic)
            ->assertOk()->assertJsonPath('data.0.id',$counselor->id)
            ->assertJsonPath('data.0.profile_public',false);
    }
    public function test_general_category_is_marked_for_plugin_filter_and_hidden_from_phone_categories(): void
    {
        [$centre,$branch,,,$topic]=$this->fixture();
        $general=DB::table('service_categories')->where('centre_id',$centre->id)
            ->where('is_general',true)->firstOrFail();
        DB::table('service_topics')->where('id',$topic)->update(['category_id'=>$general->id]);
        $groups=$this->signedGet('/api/v1/centres/'.$centre->id.'/telephone/admin/catalog')
            ->assertOk()->json('categories');
        $this->assertTrue((bool)collect($groups)->firstWhere('id',$general->id)['is_general']);
        $this->signedGet('/api/v1/centres/'.$centre->id.'/telephone/categories?branch_id='.$branch->id)
            ->assertOk()->assertJsonCount(0,'data');
    }
    public function test_dashboard_lists_pending_interest_and_filters_other_branch(): void
    {
        [$centre,$branch,$other,$category,$topic,$counselor,$slot]=$this->fixture();
        $base='/api/v1/centres/'.$centre->id.'/telephone';
        $hold=['branch_id'=>$branch->id,'category_id'=>$category,'topic_id'=>$topic,
            'counselor_id'=>$counselor->id,'slot_id'=>$slot->id,'wordpress_user_id'=>'wp-operations-1',
            'first_name'=>'مراجع','last_name'=>'داشبورد','phone'=>'09121112233'];
        $this->signedPost($base.'/holds',$hold,'operations-hold-00001')->assertCreated();
        $this->signedGet($base.'/admin/bookings?journey=interested&branch_id='.$branch->id)
            ->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.intent_status','pending');
        $this->signedGet($base.'/admin/bookings?branch_id='.$other->id)
            ->assertOk()->assertJsonPath('total',0);
        $this->signedGet($base.'/admin/bookings?payment=paid')->assertOk()->assertJsonPath('total',0);
    }

    public function test_branches_can_be_created_and_edited_without_disabling_default(): void
    {
        [$centre,$default]=$this->fixture();
        $base='/api/v1/centres/'.$centre->id.'/telephone/admin/branches';
        $body=['name'=>'شعبه تست سوم','code'=>'THIRD-TEST','timezone'=>'Asia/Tehran',
            'phone'=>'02112345678','is_active'=>1];
        $id=$this->signedPost($base,$body,'operations-create-branch-00001')->assertCreated()->json('id');
        $this->assertDatabaseHas('centre_branches',['id'=>$id,'centre_id'=>$centre->id,'name'=>'شعبه تست سوم']);
        $body['name']='شعبه ویرایش شده';$body['is_active']=0;
        $this->signedPost($base.'/'.$id,$body,'operations-update-branch-00001')->assertOk();
        $this->assertFalse(CentreBranch::findOrFail($id)->is_active);
        $body['name']=$default->name;$body['code']=$default->code;
        $this->signedPost($base.'/'.$default->id,$body,'operations-default-branch-00001')
            ->assertStatus(422);
    }

    public function test_integrations_return_status_not_merchant_secret(): void
    {
        [$centre,$branch]=$this->fixture();
        BranchIntegration::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,
            'category'=>'payment','driver'=>'zarinpal','is_active'=>true,
            'secret_payload'=>['merchant_id'=>'11111111-1111-4111-8111-111111111111']]);
        $response=$this->signedGet('/api/v1/centres/'.$centre->id.'/telephone/admin/integrations')
            ->assertOk()->assertJsonPath('services.0.driver','zarinpal');
        $response->assertDontSee('11111111-1111-4111-8111-111111111111');
    }
}
