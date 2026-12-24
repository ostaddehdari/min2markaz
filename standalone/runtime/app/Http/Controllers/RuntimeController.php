<?php
namespace App\Http\Controllers;
use App\Services\RuntimeConfig;
use Illuminate\Http\Request;
final class RuntimeController{
 public function __construct(private RuntimeConfig $config){}
 private function connection(Request $r):array{$c=$this->config->connection();abort_unless($c,503,'Install the site first');abort_unless($r->isSecure()&&hash_equals($c['domain'],$r->getHost()),403);return $c;}
 private function noStore($response){return $response->header('Cache-Control','private,no-store')->header('Referrer-Policy','no-referrer')->header('X-Content-Type-Options','nosniff');}
 public function install(Request $r){if($this->config->connection())return redirect('/connection');return $this->noStore(response()->view('install',['checks'=>$this->config->preflight($r),'rotate'=>false]));}
 public function connect(Request $r){
  $lock=fopen(storage_path('app/private/setup.lock'),'c+');abort_unless($lock&&flock($lock,LOCK_EX),503);
  try{
   $current=$this->config->connection();$rotate=$r->is('connection');abort_unless((bool)$current===$rotate,409);
   if($rotate)$this->connection($r);
   abort_unless(!in_array(false,$this->config->preflight($r),true),422,'Host requirements not met');
   $d=$r->validate(['key'=>'required|string|max:100','enrollment'=>'required|regex:/^[a-f0-9]{64}$/D']);
   $setup=base_path('SETUP-KEY.txt');
   abort_unless($rotate?password_verify($d['key'],$current['recovery_hash']):(is_file($setup)&&hash_equals(trim(file_get_contents($setup)),$d['key'])),403);
   $response=$this->config->api('/activate')->post('activate',['domain'=>$r->getHost(),'enrollment'=>$d['enrollment']]);
   abort_unless($response->successful()&&preg_match('/^[a-f0-9]{64}$/D',(string)$response->json('token'))&&$response->json('domain')===$r->getHost(),422,'Activation failed');
   $recovery=bin2hex(random_bytes(32));$this->config->save(['domain'=>$r->getHost(),'token'=>$response->json('token'),'recovery_hash'=>password_hash($recovery,PASSWORD_DEFAULT)]);
   if(is_file($setup))unlink($setup);$r->session()->invalidate();$r->session()->regenerateToken();
   return $this->noStore(response()->view('installed',['recovery'=>$recovery]));
  }finally{flock($lock,LOCK_UN);fclose($lock);}
 }
 public function rotate(Request $r){$this->connection($r);return $this->noStore(response()->view('install',['checks'=>$this->config->preflight($r),'rotate'=>true]));}
 public function health(Request $r){$c=$this->config->connection();if(!$c)return $this->noStore(response()->json(['installed'=>false,'connected'=>false],503));$this->connection($r);try{$ok=$this->config->api('/connection',$c)->get('connection')->successful();}catch(\Throwable){$ok=false;}return $this->noStore(response()->json(['installed'=>true,'connected'=>$ok],$ok?200:503));}
 public function catalog(Request $r){$c=$this->connection($r);try{$res=$this->config->api('/connection',$c)->get('connection');}catch(\Throwable){abort(503,'Connection unavailable');}abort_unless($res->successful(),503);$local=$this->config->site();$data=$res->json();foreach(['site','design','options'] as $field)$data[$field]=$local[$field];return $this->noStore(response()->json($data));}
 public function page(Request $r){if(!$this->config->connection())return redirect('/install');$this->connection($r);return $this->noStore(response()->view('site',['site'=>$this->config->site()['site']]));}
 public function media(Request $r,string $id){$this->connection($r);$s=$this->config->site();$file=$this->config->directory().'/media/'.$id;abort_unless(isset($s['media'][$id])&&is_file($file),404);return response()->file($file,['Content-Type'=>$s['media'][$id],'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private,no-store']);}
 private function external(Request $r,array $c,bool $client=true){return $this->config->api('/external',$c,$client?$r->session()->get('client_token'):null);}
 public function login(Request $r){$c=$this->connection($r);$state=bin2hex(random_bytes(32));$verifier=bin2hex(random_bytes(32));$res=$this->external($r,$c,false)->post('external/auth/start',['state'=>$state,'challenge'=>hash('sha256',$verifier)]);$url=$res->json('url');$base=rtrim($this->config->site()['parentBase'],'/');abort_unless($res->successful()&&is_string($url)&&str_starts_with($url,$base.'/'),503);$r->session()->put('authorization',compact('state','verifier'));return $this->noStore(redirect()->away($url));}
 public function callback(Request $r){$c=$this->connection($r);$pending=$r->session()->pull('authorization');$d=$r->validate(['code'=>'required|regex:/^[a-f0-9]{64}$/D','state'=>'required|regex:/^[a-f0-9]{64}$/D']);abort_unless($pending&&hash_equals($pending['state'],$d['state']),403);$res=$this->external($r,$c,false)->post('external/auth/exchange',$d+['verifier'=>$pending['verifier']]);abort_unless($res->successful()&&preg_match('/^[a-f0-9]{64}$/D',(string)$res->json('token')),403);$r->session()->regenerate();$r->session()->put('client_token',$res->json('token'));return $this->noStore(redirect('/account'));}
 public function logout(Request $r){$c=$this->connection($r);try{$this->external($r,$c)->post('external/auth/logout');}catch(\Throwable){}$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/');}
 public function session(Request $r){$c=$this->connection($r);if(!$r->session()->has('client_token'))return $this->noStore(response()->json(['authenticated'=>false]));try{$res=$this->external($r,$c)->get('external/session');}catch(\Throwable){abort(503);}if($res->status()===401){$r->session()->forget('client_token');return $this->noStore(response()->json(['authenticated'=>false]));}abort_unless($res->successful(),503);return $this->noStore(response()->json($res->json()));}
 public function proxy(Request $r,string $path){
  $uuid='[a-f0-9-]{36}';$read=['data/counselors(?:/[0-9]+)?','data/shop(?:/'.$uuid.')?','booking/slots','booking/'.$uuid.'/receipt','account/data','account/appointments/'.$uuid.'/slots','account/receipt/[0-9]+','account/tests/'.$uuid.'/(?:data|link)','account/reports/'.$uuid.'/data','shop/orders(?:/'.$uuid.')?'];
  $write=['booking/hold','booking/'.$uuid.'/checkout','account/(?:profile|intake|message)','account/appointments/'.$uuid,'account/tests/'.$uuid.'/(?:save|submit|upload)','shop/checkout'];
  abort_unless(preg_match('~^(?:'.implode('|',$r->isMethod('GET')?$read:$write).')$~D',$path),404);
  $c=$this->connection($r);$http=$this->external($r,$c);$url='external/'.$path;
  try{if($r->isMethod('GET'))$res=$http->get($url,$r->query());elseif(str_ends_with($path,'/upload')){$r->validate(['file'=>'required|file|max:10240','question_id'=>'required']);$f=$r->file('file');$res=$http->attach('file',file_get_contents($f->getRealPath()),'upload.'.$f->guessExtension())->post($url,['question_id'=>$r->input('question_id')]);}else $res=$http->post($url,$r->except('_token'));}catch(\Illuminate\Validation\ValidationException $e){throw $e;}catch(\Throwable){abort(503);}
  if($res->status()===401)$r->session()->forget('client_token');
  abort_unless($res->status()<500&&$res->status()>=200&&is_array($res->json()),502);
  if($res->successful()&&str_starts_with($path,'account/receipt/'))return $this->noStore(response()->view('receipt',['data'=>$res->json()]));
  return $this->noStore(response()->json($res->json(),$res->status()));
 }
}
