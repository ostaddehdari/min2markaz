<?php
namespace Tests\Feature;
use App\Models\{Centre,Role,User};
use App\Services\Mind2\SiteExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;
class Mind2SiteDeliveryTest extends TestCase{
 use RefreshDatabase;
 private function make(string $slug,string $phone):array{
  $c=Centre::create(['name'=>$slug,'code'=>strtoupper($slug),'timezone'=>'Asia/Tehran','is_active'=>true]);
  $s=$c->sites()->create(['slug'=>$slug,'status'=>'published','published_at'=>now(),'settings'=>['title'=>'Public title','secret'=>'PRIVATE-NOT-EXPORTED']]);
  return [$c,$s,$this->user($c,$phone,'manager')];
 }
 private function user($c,$phone,$slug){
  $role=Role::where('slug',$slug)->firstOrFail();
  $u=User::create(['first_name'=>'Test','last_name'=>'User','name'=>'Test User','phone'=>$phone,'password'=>'Testing*Password123','role'=>$slug,'role_id'=>$role->id,'centre_id'=>$c->id,'is_active'=>true,'status'=>'active','must_change_password'=>false]);
  $u->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$c->id]);return $u;
 }
 private function doc(string $text):array{
  $node=fn($id,$type,$props,$children)=>compact('id','type','props','children')+['style'=>[],'responsive'=>[],'visibility'=>[]];
  return ['product'=>'mind2-document','schemaVersion'=>1,'kind'=>'page','settings'=>[],'conditions'=>[],'nodes'=>[$node('section-1','section',[],[$node('heading-1','heading',['text'=>$text,'level'=>'h2'],[])])]];
 }
 public function test_release_preview_rollback_and_export():void{
  config(['app.url'=>'https://parent.example.test']);[$c,$s,$m]=$this->make('release-one','09120002801');[$b,$t,$other]=$this->make('release-two','09120002802');
  $base=route('mind2.builder.editor',[$c,$s->id]);$this->actingAs($m)->getJson(route('mind2.delivery.index',$c))->assertOk()->assertJsonCount(1,'data');
  $id=$this->postJson($base.'/documents',['kind'=>'page','slug'=>'custom','title'=>'Title','document'=>$this->doc('First')])->assertCreated()->json('id');
  $preview=route('mind2.delivery.preview.data',[$c,$s->id]);$publish=route('mind2.delivery.publish',[$c,$s->id]);$catalog=route('mind2.api.catalog',$s->slug);
  $this->getJson($preview)->assertOk()->assertJsonPath('design.documents.0.document.nodes.0.children.0.props.text','First');
  $this->getJson($catalog)->assertJsonCount(0,'design.documents');
  $this->actingAs($other)->getJson($preview)->assertForbidden();$this->getJson(route('mind2.delivery.details',[$b,$s->id]))->assertNotFound();
  $this->actingAs($m)->postJson($publish,['versions'=>[$id=>1]])->assertOk()->assertJsonPath('release',1);
  $this->putJson($base.'/documents/'.$id,['version'=>1,'title'=>'Changed','document'=>$this->doc('Second')])->assertOk();
  $this->postJson($publish,['versions'=>[$id=>1]])->assertConflict();
  $this->postJson($publish,['versions'=>[$id=>2]])->assertOk()->assertJsonPath('release',2);
  $this->getJson($catalog)->assertJsonPath('design.documents.0.document.nodes.0.children.0.props.text','Second');
  $this->postJson(route('mind2.delivery.rollback',[$c,$s->id]),['sequence'=>1])->assertOk()->assertJsonPath('release',3);
  $this->getJson($catalog)->assertJsonPath('design.documents.0.document.nodes.0.children.0.props.text','First');
  $this->putJson($base.'/documents/'.$id,['version'=>2,'title'=>'Draft','document'=>$this->doc('PRIVATE DRAFT')])->assertOk();
  $path=app(SiteExport::class)->build($s->refresh());$zip=new ZipArchive;$this->assertTrue($zip->open($path)===true);
  $json=$zip->getFromName('site.json');$this->assertStringNotContainsString('PRIVATE',$json);$this->assertStringContainsString('First',$json);
  foreach(['public/index.php','vendor/autoload.php','public/mind2-build/manifest.json','SETUP-KEY.txt','manifest.json','.env.example'] as $name)$this->assertNotFalse($zip->locateName($name));
  foreach(['.env','database/database.sqlite','storage/app/private/connection.enc','app/Models/Client.php','resources/views/admin'] as $name)$this->assertFalse($zip->locateName($name));
  $manifest=json_decode($zip->getFromName('manifest.json'),true);foreach($manifest['files'] as $name=>$hash){$this->assertSame($hash,hash('sha256',$zip->getFromName($name)),$name);}
  $zip->close();if($export=getenv('MIND2_CI_EXPORT_PATH'))copy($path,$export);unlink($path);
 }
 public function test_enrollment_domain_binding_client_exchange_and_revoke():void{
  config(['app.url'=>'https://parent.example.test']);[$c,$s,$m]=$this->make('auth-one','09120002803');[$b,$t,$other]=$this->make('auth-two','09120002804');$client=$this->user($c,'09120002805','client');
  $s->credential()->create(['domain'=>'site.example.test','verified_at'=>now()]);
  $api='/api/v1/mind2/sites/auth-one';$this->actingAs($m);
  $enroll=$this->postJson(route('mind2.site.enrollment',[$c,$s->id]))->assertOk()->json('enrollment');
  $this->postJson($api.'/activate',['domain'=>'wrong.example.test','enrollment'=>$enroll])->assertUnauthorized();
  $token=$this->postJson($api.'/activate',['domain'=>'site.example.test','enrollment'=>$enroll])->assertOk()->json('token');
  $this->postJson($api.'/activate',['domain'=>'site.example.test','enrollment'=>$enroll])->assertUnauthorized();
  $h=['Authorization'=>'Bearer '.$token,'X-Mind2-Domain'=>'site.example.test'];$this->getJson($api.'/external/session',$h)->assertOk()->assertJsonPath('authenticated',false);
  $this->getJson($api.'/external/account/data',$h)->assertUnauthorized();
  $this->getJson('/api/v1/mind2/sites/auth-two/external/session',$h)->assertUnauthorized();
  $state=str_repeat('1',64);$verifier=str_repeat('2',64);
  $url=$this->postJson($api.'/external/auth/start',['state'=>$state,'challenge'=>hash('sha256',$verifier)],$h)->assertOk()->json('url');
  $path=parse_url($url,PHP_URL_PATH);$this->actingAs($other)->get($path)->assertForbidden();
  $this->actingAs($client)->get($path)->assertOk();$redirect=$this->post($path)->assertRedirect()->headers->get('Location');$this->assertStringStartsWith('https://site.example.test/auth/callback?',$redirect);parse_str(parse_url($redirect,PHP_URL_QUERY),$query);
  $this->postJson($api.'/external/auth/exchange',$query+['verifier'=>str_repeat('3',64)],$h)->assertUnauthorized();
  $access=$this->postJson($api.'/external/auth/exchange',$query+['verifier'=>$verifier],$h)->assertOk()->json('token');
  $this->postJson($api.'/external/auth/exchange',$query+['verifier'=>$verifier],$h)->assertUnauthorized();
  $this->getJson($api.'/external/session',$h+['X-Mind2-Client-Token'=>$access])->assertOk()->assertJsonPath('authenticated',true);
  $this->actingAs($m)->deleteJson(route('mind2.site.token.revoke',[$c,$s->id]))->assertNoContent();$this->getJson($api.'/external/session',$h)->assertUnauthorized();
 }
}
