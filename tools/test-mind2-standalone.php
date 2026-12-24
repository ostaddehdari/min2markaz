<?php
// Run with the synthetic per-site archive extracted to a fresh independent directory.
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Request;
try {
$root=$argv[1];putenv('APP_ENV=testing');require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);$kernel->bootstrap();
$token=str_repeat('a',64);$enrollment=str_repeat('b',64);
Http::preventStrayRequests();
Http::fake(['https://parent.example.test/api/v1/mind2/sites/release-one/activate'=>Http::response(['token'=>$token,'domain'=>'site.example.test'],200),
'https://parent.example.test/api/v1/mind2/sites/release-one/connection'=>Http::response(['connected'=>true,'categories'=>[],'assessments'=>[],'counselors'=>[],'branches'=>[]],200),
'https://parent.example.test/api/v1/mind2/sites/release-one/external/data/counselors'=>Http::response(['data'=>[]],200)]);
function runtimeCheck($condition,$label){if(!$condition)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function runtimeRequest($kernel,$root,$path,$method='GET',$body=[]){
 $r=Request::create('https://site.example.test'.$path,$method,$body,[],[],['HTTPS'=>'on','DOCUMENT_ROOT'=>$root.'/public','HTTP_ACCEPT'=>'application/json']);
 $response=$kernel->handle($r);$kernel->terminate($r,$response);return $response;
}
$r=runtimeRequest($kernel,$root,'/install');runtimeCheck($r->getStatusCode()===200,'installer fresh GET');
$key=trim(file_get_contents($root.'/SETUP-KEY.txt'));$r=runtimeRequest($kernel,$root,'/install','POST',['key'=>$key,'enrollment'=>$enrollment]);runtimeCheck($r->getStatusCode()===200,'activation succeeds: '.$r->getStatusCode());
runtimeCheck(!file_exists($root.'/SETUP-KEY.txt'),'setup key consumed');$enc=file_get_contents($root.'/storage/app/private/connection.enc');runtimeCheck(!str_contains($enc,$token),'token encrypted at rest');
runtimeCheck(runtimeRequest($kernel,$root,'/install','POST',['key'=>$key,'enrollment'=>$enrollment])->getStatusCode()===409,'installation replay rejected');
runtimeCheck(runtimeRequest($kernel,$root,'/health')->getStatusCode()===200,'health connected');$r=runtimeRequest($kernel,$root,'/catalog');runtimeCheck($r->getStatusCode()===200&&str_contains($r->getContent(),'First'),'local published design');
runtimeCheck(runtimeRequest($kernel,$root,'/data/counselors')->getStatusCode()===200,'allowlisted API proxy');
runtimeCheck(runtimeRequest($kernel,$root,'/data/secret')->getStatusCode()===404,'unknown API rejected');
runtimeCheck(runtimeRequest($kernel,$root,'/')->getStatusCode()===200,'React shell served');
runtimeCheck(Http::recorded()->contains(fn($pair)=>$pair[0]->url()==='https://parent.example.test/api/v1/mind2/sites/release-one/connection'&&$pair[0]->hasHeader('Authorization','Bearer '.$token)&&$pair[0]->hasHeader('X-Mind2-Domain','site.example.test')),'site credentials only server-side');
$new=sys_get_temp_dir().'/mind2-upgrade-'.bin2hex(random_bytes(8));mkdir($new,0700);$site=json_decode(file_get_contents($root.'/site.json'),true);$site['site']['title']='Updated design';$raw=json_encode($site,JSON_THROW_ON_ERROR);file_put_contents($new.'/site.json',$raw);file_put_contents($new.'/manifest.json',json_encode(['files'=>['site.json'=>hash('sha256',$raw)]]));
passthru('php '.escapeshellarg($root.'/bin/design-release.php').' upgrade '.escapeshellarg($new),$code);runtimeCheck($code===0,'design upgrade');
runtimeCheck(str_contains(runtimeRequest($kernel,$root,'/catalog')->getContent(),'Updated design'),'updated published design rendered');
unlink($new.'/site.json');unlink($new.'/manifest.json');rmdir($new);
passthru('php '.escapeshellarg($root.'/bin/design-release.php').' rollback',$code);runtimeCheck($code===0&&file_get_contents($root.'/storage/app/private/connection.enc')===$enc,'rollback preserves connection');
runtimeCheck(str_contains(runtimeRequest($kernel,$root,'/catalog')->getContent(),'First'),'original design restored');
echo 'STANDALONE_SMOKE_COMPLETE'.PHP_EOL;
} catch (Throwable $e) {fwrite(STDERR, 'FAIL '.$e->getMessage().PHP_EOL);exit(1);}
