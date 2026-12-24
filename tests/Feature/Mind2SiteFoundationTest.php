<?php
namespace Tests\Feature;

use App\Models\Centre;
use App\Models\CentreSite;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\ServiceTopic;
use App\Models\User;
use App\Services\Mind2\DomainChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Mind2SiteFoundationTest extends TestCase
{
    use RefreshDatabase;
    private function centre(string $code): Centre {
        return Centre::create(['name'=>'مرکز '.$code,'code'=>$code,'timezone'=>'Asia/Tehran','is_active'=>true]);
    }
    private function user(Centre $centre,string $phone,string $roleSlug='manager'): User {
        $role=Role::where('slug',$roleSlug)->firstOrFail();
        $user=User::create(['first_name'=>'کاربر','last_name'=>'نمونه','name'=>'کاربر نمونه','phone'=>$phone,'password'=>'Testing*Password123','role'=>$roleSlug,'role_id'=>$role->id,'centre_id'=>$centre->id,'is_active'=>true,'status'=>'active','must_change_password'=>false]);
        $user->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id]);
        return $user;
    }
    private function published(Centre $centre,string $slug): CentreSite {
        return $centre->sites()->create(['slug'=>$slug,'status'=>'published','published_at'=>now(),'settings'=>['title'=>'عنوان '.$slug,'primaryColor'=>'#123456']]);
    }
    public function test_site_creation_validation_route_and_tenant_scope(): void {
        $a=$this->centre('M2A');$b=$this->centre('M2B');
        $manager=$this->user($a,'09120002101');
        $other=$this->user($b,'09120002102');
        $data=['slug'=>'first-site','settings'=>['title'=>'مرکز اول','primaryColor'=>'#123456']];
        $this->actingAs($manager)->postJson(route('mind2.site.store',$a),$data)->assertCreated()->assertJsonPath('status','draft');
        $site=$a->sites()->firstOrFail();
        $this->assertSame($a->id,$site->centre->id);
        $this->assertSame('مرکز اول',$site->publicSettings()['title']);
        $this->getJson(route('mind2.api.catalog',['slug'=>$site->slug]))->assertNotFound();
        $this->postJson(route('mind2.site.store',$a),['slug'=>'dashboard','settings'=>$data['settings']])->assertUnprocessable();
        $this->postJson(route('mind2.site.store',$a),$data)->assertUnprocessable();
        $this->putJson(route('mind2.site.update',[$a,$site->id]),['status'=>'published','settings'=>$data['settings']])->assertOk();
        $this->get(route('mind2.site.show',['slug'=>$site->slug]))->assertOk()->assertSee('مرکز اول');
        $this->get(route('mind2.site.about',['slug'=>$site->slug]))->assertOk();
        $this->assertSame('/dashboard',parse_url(route('dashboard'),PHP_URL_PATH));
        $this->actingAs($other)->putJson(route('mind2.site.update',[$a,$site->id]),['status'=>'disabled','settings'=>$data['settings']])->assertForbidden();
        $this->putJson(route('mind2.site.update',[$b,$site->id]),['status'=>'disabled','settings'=>$data['settings']])->assertNotFound();
        $this->getJson(route('mind2.site.session',['slug'=>$site->slug]))->assertForbidden();
        $this->actingAs($manager)->getJson(route('mind2.site.session',['slug'=>$site->slug]))->assertOk()->assertJsonPath('authenticated',true);
        $this->putJson(route('mind2.site.update',[$a,$site->id]),['status'=>'disabled','settings'=>$data['settings']])->assertOk();
        $this->getJson(route('mind2.api.catalog',['slug'=>$site->slug]))->assertNotFound();
    }
    public function test_public_api_allowlists_site_and_categories_and_hides_inactive_centre(): void {
        $a=$this->centre('M2C');$b=$this->centre('M2D');
        $site=$this->published($a,'public-site');
        $category=ServiceCategory::create(['centre_id'=>$a->id,'name'=>'خدمت عمومی']);
        ServiceCategory::create(['centre_id'=>$b->id,'name'=>'PRIVATE-OTHER-CENTRE']);
        $res=$this->getJson(route('mind2.api.catalog',['slug'=>$site->slug]))->assertOk()->assertJsonPath('apiVersion',1)->assertJsonPath('site.title','عنوان public-site')->assertJsonMissing(['name'=>'PRIVATE-OTHER-CENTRE']);
        $this->assertSame(['title','description','primaryColor','locale','direction'],array_keys($res->json('site')));
        $this->assertContains($category->id,array_column($res->json('categories'),'id'));
        $a->update(['is_active'=>false]);
        $this->getJson(route('mind2.api.catalog',['slug'=>$site->slug]))->assertNotFound();
    }
    public function test_domain_challenge_token_scope_rotation_and_revoke(): void {
        $a=$this->centre('M2E');$b=$this->centre('M2F');
        $site=$this->published($a,'remote-site');$other=$this->published($b,'remote-other');
        $manager=$this->user($a,'09120002103');
        $dns=new class extends DomainChallenge {
            public array $records=[];
            public function txtRecords(string $domain): array { return $this->records; }
        };
        $this->app->instance(DomainChallenge::class,$dns);
        $this->actingAs($manager);
        $this->postJson(route('mind2.site.domain.start',[$a,$site->id]),['domain'=>'http://127.0.0.1'])->assertUnprocessable();
        $res=$this->postJson(route('mind2.site.domain.start',[$a,$site->id]),['domain'=>'Site.Example.com.'])->assertOk()->assertJsonPath('name','_mind2-site.site.example.com');
        $this->postJson(route('mind2.site.token.issue',[$a,$site->id]))->assertConflict();
        $this->postJson(route('mind2.site.domain.verify',[$a,$site->id]))->assertUnprocessable();
        $dns->records=[$res->json('value')];
        $this->postJson(route('mind2.site.domain.verify',[$a,$site->id]))->assertOk()->assertJsonPath('verified',true);
        $this->postJson(route('mind2.site.domain.verify',[$a,$site->id]))->assertConflict();
        $token=$this->postJson(route('mind2.site.token.issue',[$a,$site->id]))->assertOk()->json('token');
        $this->assertSame(hash('sha256',$token),$site->credential()->firstOrFail()->token_hash);
        $this->assertArrayNotHasKey('token_hash',$site->credential()->firstOrFail()->toArray());
        $connection=route('mind2.api.connection',['slug'=>$site->slug]);
        $this->getJson($connection)->assertUnauthorized();
        $this->getJson($connection,['Authorization'=>'Bearer '.$token])->assertOk()->assertJsonPath('scope','catalogue:read')->assertJsonPath('domain','site.example.com');
        $this->getJson(route('mind2.api.connection',['slug'=>$other->slug]),['Authorization'=>'Bearer '.$token])->assertUnauthorized();
        $replacement=$this->postJson(route('mind2.site.token.issue',[$a,$site->id]))->assertOk()->json('token');
        $this->assertNotSame($token,$replacement);
        $this->getJson($connection,['Authorization'=>'Bearer '.$token])->assertUnauthorized();
        $this->deleteJson(route('mind2.site.token.revoke',[$a,$site->id]))->assertNoContent();
        $this->getJson($connection,['Authorization'=>'Bearer '.$replacement])->assertUnauthorized();
    }
    public function test_expired_challenge_or_token_and_rate_limit_are_enforced(): void {
        $centre=$this->centre('M2G');$site=$this->published($centre,'expiry-site');
        $manager=$this->user($centre,'09120002104');
        $secret=str_repeat('a',64);
        $site->credential()->create(['domain'=>'expiry.example.com','challenge_hash'=>hash('sha256',$secret),
            'challenge_expires_at'=>now()->subMinute(),'verified_at'=>null]);
        $this->actingAs($manager)->postJson(route('mind2.site.domain.verify',[$centre,$site->id]))->assertConflict();
        $site->credential()->update(['verified_at'=>now(),'token_hash'=>hash('sha256',$secret),'token_expires_at'=>now()->subMinute()]);
        $this->getJson(route('mind2.api.connection',['slug'=>$site->slug]),['Authorization'=>'Bearer '.$secret])->assertUnauthorized();
        $catalog=route('mind2.api.catalog',['slug'=>$site->slug]);
        // Both versioned API routes may share the throttle key. Exhaust it deliberately.
        $limited=false;
        for($i=0;$i<62;$i++){ $response=$this->getJson($catalog); if($response->status()===429){$limited=true;break;} $response->assertOk(); }
        $this->assertTrue($limited);
    }
}
