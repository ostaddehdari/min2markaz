<?php
namespace App\Services\Mind2;
use App\Models\CentreSite;
use Illuminate\Support\Facades\Storage;
use ZipArchive;
final class SiteExport{
 public function build(CentreSite $site):string{
  abort_unless(CentreSite::publiclyVisible()->whereKey($site->id)->exists(),409);
  $template=\App\Support\Mind2ReleaseAssets::runtimeTemplate();abort_unless(is_file($template),503,'بسته Runtime هنوز ساخته نشده است.');
  $base=rtrim(config('app.url'),'/');abort_unless(filter_var($base,FILTER_VALIDATE_URL)&&parse_url($base,PHP_URL_SCHEME)==='https'&&!parse_url($base,PHP_URL_USER)&&!parse_url($base,PHP_URL_QUERY)&&!parse_url($base,PHP_URL_FRAGMENT),503,'نشانی HTTPS سامانه مادر را تنظیم کنید.');
  $design=app(DesignLibrary::class)->published($site);
  $path=tempnam(storage_path('app/private'),'mind2-export-');abort_unless($path&&copy($template,$path),500);chmod($path,0600);$zip=new ZipArchive;
  try{
   abort_unless($zip->open($path)===true,500);abort_unless(json_decode($zip->getFromName('runtime-template.json')?:'{}',true)['format']??false,503);
   $options=app(SiteDesignOptions::class)->published($site);
   $mediaIds=array_values(array_unique(array_filter(array_merge($design['media']??[],[$options['site']['logoMediaId']??null]))));
   $media=[];$total=0;
   foreach($site->media()->whereIn('id',$mediaIds)->get() as $m){
    abort_unless(preg_match('/^[a-f0-9-]{36}$/D',$m->id)&&in_array($m->mime,['image/png','image/jpeg','image/gif','image/webp'],true),409);
    $disk=Storage::disk('local');abort_unless($disk->exists($m->path)&&$disk->size($m->path)<=5242880,409);$total+=$disk->size($m->path);abort_if($total>104857600,422);
    $zip->addFromString('media/'.$m->id,$disk->get($m->path));$media[$m->id]=$m->mime;
   }
   abort_unless(count($media)===count($mediaIds),409);
   $libs=app(LocalLibraries::class);foreach(($options['site']['libraries']??[]) as $selection){$entry=$libs->entry($selection['id']);if(!$entry)continue;$file=$libs->path($site,$entry);$disk=Storage::disk('local');if($disk->exists($file))$zip->addFromString('public/mind2-libraries/'.$entry['id'].'.'.$entry['kind'],$disk->get($file));}
   $siteInfo=$site->publicSettings();if(trim((string)($options['site']['name']??''))!=='')$siteInfo['title']=$options['site']['name'];if(trim((string)($options['site']['description']??''))!=='')$siteInfo['description']=$options['site']['description'];
   $json=['format'=>1,'runtimeVersion'=>'1.0.6','slug'=>$site->slug,'parentBase'=>$base,'site'=>$siteInfo,'design'=>$design,'options'=>$options,'media'=>(object)$media];
   $zip->addFromString('site.json',json_encode($json,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
   $zip->addFromString('SETUP-KEY.txt',bin2hex(random_bytes(32))."\n");
   abort_unless($zip->close(),500);abort_unless($zip->open($path)===true,500);
   $hashes=[];for($i=0;$i<$zip->numFiles;$i++){$name=$zip->getNameIndex($i);abort_unless($name&&!str_contains($name,'\\')&&!str_starts_with($name,'/')&&!preg_match('~(?:^|/)\.\.(?:/|$)~',$name),500);if(str_ends_with($name,'/'))continue;
    abort_if(in_array($name,['.env','INSTALL-KEY.txt','storage/app/private/connection.enc','storage/app/private/runtime-key','manifest.json'],true),500);
    $stream=$zip->getStream($name);abort_unless($stream,500);$hash=hash_init('sha256');hash_update_stream($hash,$stream);fclose($stream);$hashes[$name]=hash_final($hash);
   }
   $zip->addFromString('manifest.json',json_encode(['format'=>1,'files'=>$hashes],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));abort_unless($zip->close(),500);return $path;
  }catch(\Throwable $e){try{$zip->close();}catch(\Throwable){}@unlink($path);throw $e;}
 }
}
