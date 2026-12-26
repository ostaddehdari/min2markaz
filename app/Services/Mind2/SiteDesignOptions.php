<?php
namespace App\Services\Mind2;
use App\Models\CentreSite;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SiteDesignOptions {
 public function defaults():array{return ['theme'=>['primary'=>'#125f5b','background'=>'#f4f8f7','text'=>'#183637','font'=>'Tahoma','fontSize'=>16,'mobile'=>768,'tablet'=>1024],'menus'=>[]];}
 public function get(CentreSite $site):array {
  $row=DB::table('mind2_site_design_options')->where('centre_site_id',$site->id)->first();
  $defaults=$this->defaults();$defaults['theme']['primary']=$site->publicSettings()['primaryColor'];
  return $row?['version'=>(int)$row->version,'options'=>json_decode($row->options,true,512,JSON_THROW_ON_ERROR)]:['version'=>0,'options'=>$defaults];
 }
 public function published(CentreSite $site):array {
  $options=$this->get($site)['options'];
  foreach($options['menus'] as &$menu){
   $map=[];foreach($menu['items'] as $item)if($this->link($site,$item['url']))$map[$item['id']]=$item;
   $menu['items']=array_values(array_filter($map,function($item)use($map){$parent=$item['parent'];$seen=[];while($parent!==null){if(!isset($map[$parent])||isset($seen[$parent]))return false;$seen[$parent]=true;$parent=$map[$parent]['parent'];}return true;}));
  }unset($menu);return $options;
 }
 private function ensure(bool $ok,string $msg):void{if(!$ok)throw ValidationException::withMessages(['options'=>$msg]);}
 private function slug(mixed $v):bool{return is_string($v)&&strlen($v)<=80&&preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$v)===1;}
 private function exact(array $v,array $keys):bool{return count($v)===count($keys)&&!array_diff(array_keys($v),$keys);}
 public function validate(CentreSite $site,array $options):array{
  $this->ensure(($this->exact($options,['theme','menus'])||$this->exact($options,['theme','menus','primaryMenu'])),'Invalid options');
  $t=$options['theme'];$menus=$options['menus'];
  $this->ensure(is_array($t)&&$this->exact($t,['primary','background','text','font','fontSize','mobile','tablet']),'Invalid theme');
  foreach(['primary','background','text'] as $k)$this->ensure(is_string($t[$k])&&preg_match('/^#[a-f0-9]{6}$/iD',$t[$k])===1,'Invalid color');
  $this->ensure(in_array($t['font'],['Tahoma','Arial','system-ui'],true)&&is_int($t['fontSize'])&&$t['fontSize']>=12&&$t['fontSize']<=24,'Invalid font');
  $this->ensure(is_int($t['mobile'])&&is_int($t['tablet'])&&$t['mobile']>=480&&$t['mobile']<=900&&$t['tablet']>=$t['mobile']+100&&$t['tablet']<=1400,'Invalid breakpoints');
  $this->ensure(is_array($menus)&&array_is_list($menus)&&count($menus)<=20,'Invalid menus');$ids=[];
  foreach($menus as $m){
   $this->ensure(is_array($m)&&$this->exact($m,['id','title','items'])&&$this->slug($m['id'])&&!isset($ids[$m['id']])&&is_string($m['title'])&&mb_strlen($m['title'])<=100&&trim($m['title'])!=='','Invalid menu');
   $ids[$m['id']]=true;$items=$m['items'];$this->ensure(is_array($items)&&array_is_list($items)&&count($items)<=100,'Invalid menu items');$map=[];
   foreach($items as $i){
    $this->ensure(is_array($i)&&$this->exact($i,['id','parent','label','url'])&&$this->slug($i['id'])&&!isset($map[$i['id']])&&($i['parent']===null||$this->slug($i['parent']))&&is_string($i['label'])&&trim($i['label'])!==''&&mb_strlen($i['label'])<=120,'Invalid menu item');
    $this->ensure(is_string($i['url'])&&$this->link($site,$i['url']),'Invalid menu link');$map[$i['id']]=$i;
   }
   foreach($map as $i){$seen=[$i['id']=>true];$parent=$i['parent'];$depth=0;while($parent!==null){
    $this->ensure(isset($map[$parent])&&!isset($seen[$parent])&&++$depth<=5,'Invalid menu hierarchy');$seen[$parent]=true;$parent=$map[$parent]['parent'];
   }}
  }if(array_key_exists('primaryMenu',$options))$this->ensure($options['primaryMenu']===null||(is_string($options['primaryMenu'])&&isset($ids[$options['primaryMenu']])),'Invalid primary menu');return $options;
 }
 private function link(CentreSite $site,string $url):bool {
  if(strlen($url)>1000||preg_match('/[\x00-\x20\x7f]/',$url)||str_contains($url,chr(92)))return false;
  if(in_array($url,['/','/about','/services','/counselors','/book','/shop','/account'],true))return true;
  if(preg_match('~^/p/([a-z0-9]+(?:-[a-z0-9]+)*)$~D',$url,$m))return $site->documents()->where('kind','page')->where('slug',$m[1])->whereNull('archived_at')->whereNotNull('published_revision_id')->exists();
  if(preg_match('~^/services/([1-9][0-9]*)$~D',$url,$m))return \App\Models\ServiceTopic::whereKey($m[1])->where('is_active',true)->whereHas('category',fn($q)=>$q->where('centre_id',$site->centre_id)->where('is_general',false))->exists();
  if(preg_match('~^/counselors/([1-9][0-9]*)$~D',$url,$m))return app(PublicCatalogue::class)->counselorQuery($site)->whereKey($m[1])->exists();
  $parts=parse_url($url);return is_array($parts)&&in_array(strtolower($parts['scheme']??''),['http','https'],true)&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass'])&&filter_var($url,FILTER_VALIDATE_URL)!==false;
 }
 public function save(CentreSite $site,int $version,array $options):array{
  return DB::transaction(function()use($site,$version,$options){
   CentreSite::whereKey($site->id)->lockForUpdate()->firstOrFail();$before=$this->get($site);abort_unless($before['version']===$version,409,'Design settings changed');$this->validate($site,$options);
   DB::table('mind2_site_design_options')->updateOrInsert(['centre_site_id'=>$site->id],['version'=>$version+1,'options'=>json_encode($options,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now(),'created_at'=>now()]);
   return $this->get($site);
  });
 }
}
