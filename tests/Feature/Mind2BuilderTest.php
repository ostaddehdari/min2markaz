<?php
namespace Tests\Feature;
use App\Models\Centre;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Mind2BuilderTest extends TestCase {
 use RefreshDatabase;
 private function setupSite(string $label,string $phone):array {
  $centre=Centre::create(['name'=>$label,'code'=>$label,'timezone'=>'Asia/Tehran','is_active'=>true]);
  $role=Role::where('slug','manager')->firstOrFail();
  $manager=User::create(['first_name'=>'Test','last_name'=>'Manager','name'=>'Test Manager','phone'=>$phone,'password'=>'Testing*Password123','role'=>'manager','role_id'=>$role->id,'centre_id'=>$centre->id,'is_active'=>true,'status'=>'active','must_change_password'=>false]);
  $manager->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id]);
  $site=$centre->sites()->create(['slug'=>strtolower($label),'status'=>'published','published_at'=>now(),'settings'=>['title'=>$label]]);
  return [$centre,$site,$manager,route('mind2.builder.editor',[$centre,$site->id])];
 }
 private function node(string $id,string $type,array $props=[],array $children=[]):array {
  return compact('id','type','props','children')+['style'=>[],'responsive'=>[],'visibility'=>[]];
 }
 private function doc(string $text='Initial',string $kind='page',?string $media=null):array {
  $children=[$this->node('heading-1','heading',['text'=>$text,'level'=>'h2'])];
  if($media)$children[]=$this->node('image-1','image',['mediaId'=>$media,'alt'=>'image']);
  $nodes=$kind==='page'?[$this->node('section-1','section',[],$children)]:[$this->node('row-1','row',[],[$this->node('col-1','column',['width'=>12],$children)])];
  return ['product'=>'mind2-document','schemaVersion'=>1,'kind'=>$kind,'settings'=>$kind==='header'?['sticky'=>true,'stickyMobile'=>false,'priority'=>80]:[],'conditions'=>[],'nodes'=>$nodes];
 }
 private function createDoc($url,$kind='page',$slug='custom',$doc=null) {
  return $this->postJson($url.'/documents',['kind'=>$kind,'slug'=>$slug,'title'=>'Title','document'=>$doc??$this->doc('Initial',$kind)]);
 }
 public function test_revision_publish_rollback_archive_and_site_scope():void {
  [$a,$site,$manager,$base]=$this->setupSite('BuilderA','09120002201');
  [$b,$other,$otherManager,$otherBase]=$this->setupSite('BuilderB','09120002202');
  $this->actingAs($manager)->get($base)->assertOk()->assertSee('mind2-editor');
  $created=$this->createDoc($base)->assertCreated()->assertJsonPath('version',1);
  $id=$created->json('id');$rev=$created->json('revisions.0.id');$url=$base.'/documents/'.$id;
  $catalog=route('mind2.api.catalog',['slug'=>$site->slug]);$page=route('mind2.site.page',['slug'=>$site->slug,'page'=>'custom']);
  $this->createDoc($base)->assertConflict();
  $this->getJson($catalog)->assertJsonCount(0,'design.documents');$this->get($page)->assertNotFound();
  $this->postJson($url.'/publish',['version'=>1])->assertOk();
  $this->getJson($catalog)->assertJsonPath('design.documents.0.document.nodes.0.children.0.props.text','Initial');
  $this->get($page)->assertOk();
  $this->putJson($url,['version'=>1,'title'=>'Changed','document'=>$this->doc('Changed')])->assertOk()->assertJsonPath('version',2);
  $this->putJson($url,['version'=>1,'title'=>'Lost','document'=>$this->doc('Lost')])->assertConflict();
  $this->getJson($catalog)->assertJsonPath('design.documents.0.document.nodes.0.children.0.props.text','Initial');
  $this->postJson($url.'/publish',['version'=>2])->assertOk();
  $this->getJson($catalog)->assertJsonPath('design.documents.0.document.nodes.0.children.0.props.text','Changed');
  $this->postJson($url.'/restore',['version'=>2,'revision'=>$rev])->assertOk()->assertJsonPath('version',3)->assertJsonPath('draft.nodes.0.children.0.props.text','Initial');
  $this->getJson($catalog)->assertJsonPath('design.documents.0.document.nodes.0.children.0.props.text','Changed');
  $this->postJson($url.'/publish',['version'=>3])->assertOk();
  $this->actingAs($otherManager)->getJson($url)->assertForbidden();
  $this->getJson($otherBase.'/documents/'.$id)->assertNotFound();
  $this->actingAs($manager)->deleteJson($url,['version'=>3])->assertNoContent();
  $this->get($page)->assertNotFound();$this->getJson($catalog)->assertJsonCount(0,'design.documents');
 }
 public function test_validation_and_layouts():void {
  [, $site,$manager,$base]=$this->setupSite('BuilderC','09120002203');$this->actingAs($manager);
  $bad=$this->doc();$bad['nodes'][]=$this->node('x','button',['url'=>'javascript:alert(1)']);
  $this->createDoc($base,'page','unsafe',$bad)->assertUnprocessable();
  $bad=$this->doc();$bad['nodes'][0]['style']=['rawCss'=>'url(evil)'];
  $this->createDoc($base,'page','unsafe',$bad)->assertUnprocessable();
  $bad=$this->doc();$bad['nodes'][]=$bad['nodes'][0];
  $this->createDoc($base,'page','unsafe',$bad)->assertUnprocessable();
  foreach(['header','footer'] as $kind){
   $doc=$this->doc('Layout',$kind);$doc['conditions']=[['scope'=>'page','value'=>'home','exclude'=>false]];
   $result=$this->createDoc($base,$kind,'layout',$doc)->assertCreated();
   $this->postJson($base.'/documents/'.$result->json('id').'/publish',['version'=>1])->assertOk();
  }
  $this->getJson(route('mind2.api.catalog',['slug'=>$site->slug]))->assertJsonCount(2,'design.documents')->assertJsonFragment(['sticky'=>true,'stickyMobile'=>false,'priority'=>80]);
 }
 public function test_private_media_and_published_media_scope():void {
  Storage::fake('local');
  [, $site,$manager,$base]=$this->setupSite('BuilderD','09120002204');
  [, $other,$otherManager,$otherBase]=$this->setupSite('BuilderE','09120002205');
  $img=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9ZkAAAAASUVORK5CYII=');
  $this->actingAs($manager);
  $upload=$this->postJson($base.'/media',['file'=>UploadedFile::fake()->createWithContent('fixture.png',$img)])->assertCreated()->assertJsonPath('mime','image/png');
  $id=$upload->json('id');$this->assertArrayNotHasKey('path',$upload->json());
  $public=route('mind2.site.media',['slug'=>$site->slug,'media'=>$id]);
  $this->get($public)->assertNotFound();$this->get($base.'/media/'.$id)->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
  $this->actingAs($otherManager)->get($base.'/media/'.$id)->assertForbidden();
  $this->createDoc($otherBase,'page','foreign',$this->doc('Foreign','page',$id))->assertUnprocessable();
  $this->actingAs($manager);$d=$this->createDoc($base,'page','image',$this->doc('Image','page',$id))->assertCreated();
  $this->postJson($base.'/documents/'.$d->json('id').'/publish',['version'=>1])->assertOk();
  $this->get($public)->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
  $this->get(route('mind2.site.media',['slug'=>$other->slug,'media'=>$id]))->assertNotFound();
  $this->postJson($base.'/media',['file'=>UploadedFile::fake()->createWithContent('malicious.svg','<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertUnprocessable();
 }
}
