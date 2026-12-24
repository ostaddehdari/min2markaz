<?php
namespace App\Services;
use Illuminate\Support\Facades\{Crypt,Http};
final class RuntimeConfig{
 public static function key():string{
  $p=storage_path('app/private/runtime-key');$f=fopen($p,'c+');if(!$f)throw new \RuntimeException('Private storage is not writable');
  flock($f,LOCK_EX);$key=trim(stream_get_contents($f));if($key===''){$key='base64:'.base64_encode(random_bytes(32));ftruncate($f,0);rewind($f);fwrite($f,$key);fflush($f);chmod($p,0600);}fclose($f);return $key;
 }
 public function directory():string{
  $active=storage_path('app/private/active-design');
  if(is_file($active)){$id=trim(file_get_contents($active));if(preg_match('/^[a-f0-9]{64}$/D',$id)&&is_file(storage_path('app/private/releases/'.$id.'/site.json')))return storage_path('app/private/releases/'.$id);}
  return base_path();
 }
 public function site():array{
  $d=json_decode(file_get_contents($this->directory().'/site.json'),true,512,JSON_THROW_ON_ERROR);
  if(($d['format']??null)!==1||!preg_match('/^[a-z0-9-]{3,80}$/D',$d['slug']??''))throw new \RuntimeException('Invalid site manifest');
  $u=parse_url($d['parentBase']??'');if(($u['scheme']??null)!=='https'||empty($u['host'])||isset($u['user'],$u['pass'])||isset($u['user'])||isset($u['pass'])||isset($u['query'])||isset($u['fragment']))throw new \RuntimeException('Invalid API address');
  return $d;
 }
 public function connection():?array{
  $p=storage_path('app/private/connection.enc');if(!is_file($p))return null;
  return json_decode(Crypt::decryptString(file_get_contents($p)),true,512,JSON_THROW_ON_ERROR);
 }
 public function save(array $value):void{$this->atomic(storage_path('app/private/connection.enc'),Crypt::encryptString(json_encode($value,JSON_THROW_ON_ERROR)));}
 public function atomic(string $path,string $data):void{
  $tmp=tempnam(dirname($path),'mind2-');try{if(file_put_contents($tmp,$data,LOCK_EX)!==strlen($data))throw new \RuntimeException('Write failed');chmod($tmp,0600);if(!rename($tmp,$path))throw new \RuntimeException('Write failed');}finally{if(is_file($tmp))unlink($tmp);}
 }
 public function api(string $path,?array $connection=null,?string $client=null){
  $s=$this->site();$h=Http::acceptJson()->timeout(15)->connectTimeout(5)->withOptions(['allow_redirects'=>false])->baseUrl(rtrim($s['parentBase'],'/').'/api/v1/mind2/sites/'.$s['slug']);
  if($connection)$h=$h->withToken($connection['token'])->withHeaders(['X-Mind2-Domain'=>$connection['domain']]);
  if($client)$h=$h->withHeaders(['X-Mind2-Client-Token'=>$client]);return $h;
 }
 public function preflight(\Illuminate\Http\Request $r):array{
  $checks=['PHP 8.3+'=>version_compare(PHP_VERSION,'8.3','>='),'HTTPS'=>$r->isSecure(),'Document root'=>realpath((string)$r->server('DOCUMENT_ROOT'))===realpath(public_path()),'Private storage'=>is_writable(storage_path('app/private'))&&is_writable(storage_path('framework/sessions'))&&is_writable(storage_path('framework/views'))&&is_writable(base_path('bootstrap/cache'))];
  foreach(['openssl','curl','mbstring','fileinfo','dom','ctype','tokenizer','zip'] as $e)$checks[$e]=extension_loaded($e);
  $manifest=json_decode(file_get_contents(base_path('manifest.json')),true);$checks['Package integrity']=isset($manifest['files']['site.json'])&&hash_equals($manifest['files']['site.json'],hash_file('sha256',base_path('site.json')));
  return $checks;
 }
}
