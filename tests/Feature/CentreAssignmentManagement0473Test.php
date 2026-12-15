<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Assessment;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CentreAssignmentManagement0473Test extends TelephoneBookingStage01Test
{
    public function test_manager_can_assign_multiple_counselors_edit_and_delete_one_mapping(): void
    {
        $fixture=$this->fixture();
        $centre=$fixture[0];$topic=$fixture[4];$first=$fixture[5];
        $manager=User::where('phone','09129998801')->firstOrFail();
        $role=Role::where('slug','counselor')->firstOrFail();
        $second=User::create(['first_name'=>'مشاور','last_name'=>'دوم','name'=>'مشاور دوم',
            'phone'=>'09129998803','password'=>'ValidPass123!','role'=>'counselor','role_id'=>$role->id,
            'centre_id'=>$centre->id,'status'=>'active','is_active'=>true]);
        $second->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id]);
        $this->actingAs($manager)->post(route('centres.appointments-settings.mappings.store',$centre),[
            'counselor_ids'=>[$first->id,$second->id], 'topic_id'=>$topic, 'price_override'=>700000,
            'is_active'=>1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('counselor_topics',['user_id'=>$first->id,'topic_id'=>$topic,'price_override'=>700000]);
        $this->assertDatabaseHas('counselor_topics',['user_id'=>$second->id,'topic_id'=>$topic,'price_override'=>700000]);
        $this->actingAs($manager)->put(route('centres.operations.mapping.update',[$centre,$second->id,$topic]),[
            'counselor_id'=>$second->id,'topic_id'=>$topic,'price_override'=>850000,'is_active'=>0,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('counselor_topics',['user_id'=>$second->id,'topic_id'=>$topic,'price_override'=>850000,'is_active'=>false]);
        $this->actingAs($manager)->delete(route('centres.operations.mapping.delete',[$centre,$second->id,$topic]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('counselor_topics',['user_id'=>$second->id,'topic_id'=>$topic]);
        $this->assertDatabaseHas('counselor_topics',['user_id'=>$first->id,'topic_id'=>$topic]);
    }

    public function test_assessment_rule_can_be_removed_from_its_own_centre(): void
    {
        $fixture=$this->fixture();
        $centre=$fixture[0];$topic=$fixture[4];
        $manager=User::where('phone','09129998801')->firstOrFail();
        DB::table('topic_assessment_delivery_rules')->insert([
            'centre_id'=>$centre->id,'topic_id'=>$topic,'assessment_bundle_id'=>123456,
            'auto_assign'=>true,'delivery_mode'=>'all','include_second_client'=>false,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($manager)->delete(route('centres.operations.auto-bundle.delete',[$centre,$topic]))
            ->assertSessionHasNoErrors()->assertRedirect(route('centres.operations',$centre).'#assessment-assignments');
        $this->assertDatabaseMissing('topic_assessment_delivery_rules',['centre_id'=>$centre->id,'topic_id'=>$topic]);
    }

    public function test_topic_rule_accepts_one_published_test_and_keeps_bundle_rules_compatible(): void
    {
        [$centre, , , , $topic] = $this->fixture();
        $manager=User::where('phone','09129998801')->firstOrFail();
        $assessment=Assessment::create(['public_id'=>fake()->uuid(),'centre_id'=>$centre->id,
            'code'=>'SINGLE-TEST-0480','title'=>'آزمون تکی','status'=>'draft',
            'created_by'=>$manager->id,'updated_by'=>$manager->id]);
        $version=$assessment->versions()->create(['version_number'=>1,'status'=>'published',
            'scoring_method'=>'sum','created_by'=>$manager->id]);
        $assessment->update(['status'=>'published','current_version_id'=>$version->id]);
        $this->actingAs($manager)->post(route('centres.operations.auto-bundle',$centre),[
            'topic_id'=>$topic,'assessment_id'=>$assessment->id,'delivery_mode'=>'all',
            'auto_assign'=>1,'include_second_client'=>0,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('topic_assessment_delivery_rules',[
            'centre_id'=>$centre->id,'topic_id'=>$topic,'assessment_id'=>$assessment->id,
            'assessment_bundle_id'=>null,'auto_assign'=>true,
        ]);
    }

    public function test_secretary_can_select_and_activate_single_published_test_without_bundle_or_appointment(): void
    {
        [$centre,$branch,,,$topic]=$this->fixture();
        $manager=User::where('phone','09129998801')->firstOrFail();
        $secretaryRole=Role::where('slug','secretary')->firstOrFail();
        $secretary=User::create(['first_name'=>'منشی','last_name'=>'آزمون','name'=>'منشی آزمون',
            'phone'=>'09129998804','password'=>'ValidPass123!','role'=>'secretary','role_id'=>$secretaryRole->id,
            'centre_id'=>$centre->id,'status'=>'active','is_active'=>true]);
        $secretary->roleAssignments()->create(['role_id'=>$secretaryRole->id,'centre_id'=>$centre->id,'branch_id'=>$branch->id]);
        $clientRole=Role::where('slug','client')->firstOrFail();
        $clientUser=User::create(['first_name'=>'مراجع','last_name'=>'آزمون','name'=>'مراجع آزمون',
            'phone'=>'09129998805','password'=>'ValidPass123!','role'=>'client','role_id'=>$clientRole->id,
            'centre_id'=>$centre->id,'status'=>'active','is_active'=>true]);
        $client=Client::create(['user_id'=>$clientUser->id,'centre_id'=>$centre->id,
            'client_code'=>'TEST-SINGLE-0483','status'=>'active','created_by'=>$manager->id]);
        $assessment=Assessment::create(['public_id'=>fake()->uuid(),'centre_id'=>$centre->id,
            'code'=>'SINGLE-TEST-0483','title'=>'آزمون تکی ویژه منشی','status'=>'draft',
            'created_by'=>$manager->id,'updated_by'=>$manager->id]);
        $version=$assessment->versions()->create(['version_number'=>1,'status'=>'published',
            'scoring_method'=>'sum','created_by'=>$manager->id]);
        $assessment->update(['status'=>'published','current_version_id'=>$version->id]);
        $this->actingAs($manager)->post(route('centres.operations.auto-bundle',$centre),[
            'topic_id'=>$topic,'assessment_id'=>$assessment->id,'delivery_mode'=>'all','auto_assign'=>1,
        ])->assertSessionHasNoErrors();
        $response=$this->actingAs($secretary)->getJson(route('appointments.calendar.api.desk.client',$client).'?topic_id='.$topic)->assertOk();
        $available=collect($response->json('tests.available'));
        $this->assertTrue($available->contains(fn($item)=>$item['id']===$assessment->id&&$item['suggested']));
        $this->actingAs($secretary)->postJson(route('appointments.calendar.api.desk.assign',$client),[
            'assessment_id'=>$assessment->id,'idempotency_key'=>fake()->uuid(),
        ])->assertOk()->assertJsonPath('message','آزمون برای مراجع فعال است. لینک با شماره معتبر در صف پیامک قرار می‌گیرد.');
        $this->assertDatabaseHas('assessment_assignments',[
            'centre_id'=>$centre->id,'client_id'=>$client->id,'assessment_id'=>$assessment->id,'status'=>'not_started',
        ]);
    }
}
