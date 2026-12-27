<?php
namespace App\Services\Mind2;
use App\Models\CentreSite;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SiteDesignOptions {
 public function defaults():array{return [
  'theme'=>['primary'=>'#125f5b','background'=>'#f4f8f7','text'=>'#183637','font'=>'Tahoma','fontSize'=>16,'mobile'=>768,'tablet'=>1024],
  'menus'=>[],'primaryMenu'=>null,
  'site'=>['name'=>'','description'=>'','logoMediaId'=>null,'fontName'=>'Tahoma','fontData'=>null,'fontMime'=>null,'customCss'=>'','customJs'=>'','libraries'=>[]],
 ];}
 public function get(CentreSite $site):array {
  $row=DB::table('mind2_site_design_options')->where('centre_site_id',$site->id)->first();
  $defaults=$this->defaults();$defaults['theme']['primary']=$site->publicSettings()['primaryColor'];
  if(!$row)return ['version'=>0,'options'=>$defaults];
  $stored=json_decode($row->options,true,512,JSON_THROW_ON_ERROR);
  $options=$defaults;
  foreach(['theme','site'] as $key)if(is_array($stored[$key]??null))$options[$key]=array_replace($options[$key],$stored[$key]);
  if(is_array($stored['menus']??null))$options['menus']=$stored['menus'];
  if(array_key_exists('primaryMenu',$stored))$options['primaryMenu']=$stored['primaryMenu'];
  return ['version'=>(int)$row->version,'options'=>$options];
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
  $this->ensure($this->exact($options,['theme','menus','primaryMenu','site']),'Invalid options');
  $t=$options['theme'];$menus=$options['menus'];$s=$options['site'];
  $this->ensure(is_array($t)&&$this->exact($t,['primary','background','text','font','fontSize','mobile','tablet']),'Invalid theme');
  foreach(['primary','background','text'] as $k)$this->ensure(is_string($t[$k])&&preg_match('/^#[a-f0-9]{6}$/iD',$t[$k])===1,'Invalid color');
  $this->ensure(in_array($t['font'],['Tahoma','Arial','system-ui'],true)&&is_int($t['fontSize'])&&$t['fontSize']>=12&&$t['fontSize']<=24,'Invalid theme font');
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
  }
  $this->ensure($options['primaryMenu']===null||(is_string($options['primaryMenu'])&&isset($ids[$options['primaryMenu']])),'Invalid primary menu');
  $this->ensure(is_array($s)&&$this->exact($s,['name','description','logoMediaId','fontName','fontData','fontMime','customCss','customJs','libraries']),'Invalid site settings');
  $this->ensure(is_string($s['name'])&&mb_strlen($s['name'])<=140,'Invalid site name');
  $this->ensure(is_string($s['description'])&&mb_strlen($s['description'])<=500,'Invalid site description');
  $this->ensure($s['logoMediaId']===null||(is_string($s['logoMediaId'])&&preg_match('/^[a-f0-9-]{36}$/D',$s['logoMediaId'])===1&&$site->media()->whereKey($s['logoMediaId'])->exists()),'Invalid site logo');
  $this->ensure(is_string($s['fontName'])&&preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,39}$/D',$s['fontName'])===1,'Invalid custom font name');
  $this->ensure($s['fontData']===null||(is_string($s['fontData'])&&strlen($s['fontData'])<=1500000&&preg_match('~^data:(font/woff2|font/woff|font/ttf|application/font-sfnt);base64,([A-Za-z0-9+/=]+)$~D',$s['fontData'],$font)===1&&base64_decode($font[2],true)!==false&&strlen(base64_decode($font[2],true))<=1048576),'Invalid font file');
  $this->ensure($s['fontMime']===null||in_array($s['fontMime'],['font/woff2','font/woff','font/ttf','application/font-sfnt'],true),'Invalid font MIME');
  $this->ensure($s['fontData']===null||$s['fontMime']!==null,'Font MIME is required when a font file is stored');
  $this->ensure(is_string($s['customCss'])&&mb_strlen($s['customCss'])<=40000,'Custom CSS is too large');
  $this->ensure(is_string($s['customJs'])&&mb_strlen($s['customJs'])<=30000,'Custom JavaScript is too large');
  $this->ensure(is_array($s['libraries'])&&array_is_list($s['libraries'])&&count($s['libraries'])<=30,'Invalid library selection');
  $list=app(LocalLibraries::class);$installed=array_column($list->installed($site),'id');$selected=[];
  foreach($s['libraries'] as $l){$this->ensure(is_array($l)&&$this->exact($l,['id','scope'])&&is_string($l['id'])&&in_array($l['id'],$installed,true)&&!isset($selected[$l['id']])&&is_string($l['scope'])&&($l['scope']==='all'||$this->slug($l['scope'])),'Invalid library scope');$selected[$l['id']]=true;}
  return $options;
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
   CentreSite::whereKey($site->id)->lockForUpdate()->firstOrFail();$before=$this->get($site);abort_unless($before['version']===$version,409,'Design settings changed');if(is_array($options['site']??null)&&!array_key_exists('libraries',$options['site']))$options['site']['libraries']=$before['options']['site']['libraries']??[];$this->validate($site,$options);
   DB::table('mind2_site_design_options')->updateOrInsert(['centre_site_id'=>$site->id],['version'=>$version+1,'options'=>json_encode($options,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now(),'created_at'=>now()]);
   return $this->get($site);
  });
 }
}
