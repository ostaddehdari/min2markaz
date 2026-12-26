<?php
namespace Tests\Feature;
use App\Models\{Centre,Role,User};
use App\Services\Mind2\SiteDesignOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class Mind2DesignOptionsTest extends TestCase{
 use RefreshDatabase;
 private function site(string $name,string $phone):array{
  $centre=Centre::create(['name'=>$name,'code'=>$name,'timezone'=>'Asia/Tehran','is_active'=>true]);$role=Role::where('slug','manager')->firstOrFail();
  $user=User::create(['first_name'=>'Test','last_name'=>'Manager','name'=>'Test Manager','phone'=>$phone,'password'=>'Testing*Password123','role'=>'manager','role_id'=>$role->id,'centre_id'=>$centre->id,'status'=>'active','is_active'=>true,'must_change_password'=>false]);
  $user->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id]);$site=$centre->sites()->create(['slug'=>strtolower($name),'status'=>'published','published_at'=>now(),'settings'=>['title'=>$name]]);
  return [$site,$user,route('mind2.builder.editor',[$centre,$site->id]).'/options'];
 }
 public function test_independent_versioned_menus_and_theme_validate_scope():void{
  [$a,$manager,$uri]=$this->site('DesignOne','09120003101');[$b,$other,$uri2]=$this->site('DesignTwo','09120003102');
  $this->actingAs($manager)->getJson($uri)->assertOk()->assertJsonPath('version',0);$o=app(SiteDesignOptions::class)->defaults();$o['theme']['mobile']=650;
  $o['menus']=[['id'=>'main','title'=>'Main','items'=>[['id'=>'root','parent'=>null,'label'=>'Root','url'=>'/'],['id'=>'child','parent'=>'root','label'=>'Child','url'=>'/services']]],['id'=>'footer','title'=>'Footer','items'=>[['id'=>'link','parent'=>null,'label'=>'Link','url'=>'https://example.com']]]];
  $this->putJson($uri,['version'=>0,'options'=>$o])->assertOk()->assertJsonPath('version',1);
  $this->putJson($uri,['version'=>0,'options'=>$o])->assertConflict();
  $catalog=route('mind2.api.catalog',['slug'=>$a->slug]);$this->getJson($catalog)->assertOk()->assertJsonPath('options.theme.mobile',650)->assertJsonCount(2,'options.menus');
  $this->getJson(route('mind2.api.catalog',['slug'=>$b->slug]))->assertJsonCount(0,'options.menus');
  $bad=$o;$bad['menus'][0]['items'][0]['parent']='child';$this->putJson($uri,['version'=>1,'options'=>$bad])->assertUnprocessable();
  $bad=$o;$bad['menus'][0]['items'][0]['url']='javascript:alert(1)';$this->putJson($uri,['version'=>1,'options'=>$bad])->assertUnprocessable();
  $bad=$o;$bad['menus'][0]['items'][0]['url']='/p/missing';$this->putJson($uri,['version'=>1,'options'=>$bad])->assertUnprocessable();
  $bad=$o;$bad['theme']['tablet']=600;$this->putJson($uri,['version'=>1,'options'=>$bad])->assertUnprocessable();
  $o['menus']=[$o['menus'][1]];$this->putJson($uri,['version'=>1,'options'=>$o])->assertOk()->assertJsonPath('version',2)->assertJsonCount(1,'options.menus');
  $this->actingAs($other)->putJson($uri,['version'=>2,'options'=>$o])->assertForbidden();
 }

 public function test_website_workspace_manager_scope_and_primary_menu():void{
  [$a,$manager,$uri]=$this->site('WorkspaceOne','09120003111');[$b,$other,$uri2]=$this->site('WorkspaceTwo','09120003112');$centre=$a->centre;
  $this->actingAs($manager)->get(route('dashboard'))->assertOk()->assertSee('مدیریت وب‌سایت مرکز');
  foreach(['overview','pages','headers','footers','menus','ai','export'] as $section){
   $this->get(route('mind2.website',[$centre,$section]))->assertOk()->assertSee('mind2-management');
  }
  $this->get(route('mind2.website',[$centre,'pages','site'=>$b->id]))->assertNotFound();
  $this->get(route('mind2.website',[$b->centre,'pages']))->assertForbidden();
  $o=app(SiteDesignOptions::class)->defaults();$o['menus']=[['id'=>'main','title'=>'Main','items'=>[['id'=>'root','parent'=>null,'label'=>'Root','url'=>'/']]]];$o['primaryMenu']='main';
  $this->putJson($uri,['version'=>0,'options'=>$o])->assertOk()->assertJsonPath('options.primaryMenu','main');
  $this->getJson(route('mind2.api.catalog',['slug'=>$a->slug]))->assertOk()->assertJsonPath('options.primaryMenu','main');
  $o['primaryMenu']='missing';$this->putJson($uri,['version'=>1,'options'=>$o])->assertUnprocessable();
  $this->actingAs($other)->get(route('mind2.website',[$centre,'pages']))->assertForbidden();
 }
}
