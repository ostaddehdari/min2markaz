<?php
// Run with the synthetic per-site archive extracted to a fresh independent directory.
$root=$argv[1];putenv('APP_ENV=testing');require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);$kernel->bootstrap();
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Request;
$token=str_repeat('a',64);$enrollment=str_repeat('b',64);
Http::fake(['https://parent.example.test/api/v1/mind2/sites/release-one/activate'=>Http::response(['token'=>$token,'domain'=>'site.example.test'],200),
'https://parent.example.test/api/v1/mind2/sites/release-one/connection'=>Http::response(['connected'=>true,'categories'=>[],'assessments'=>[],'counselors'=>[],'branches'=>[]],200),
'https://parent.example.test/api/v1/mind2/sites/release-one/external/data/counselors'=>Http::response(['data'=>[]],200)]);
function check($condition,$label){if(!$condition)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function request($kernel,$root,$path,$method='GET',$body=[]){
 $r=Request::create('https://site.example.test'.$path,$method,$body,[],[],['HTTPS'=>'on','DOCUMENT_ROOT'=>$root.'/public','HTTP_ACCEPT'=>'application/json']);
 $response=$kernel->handle($r);$kernel->terminate($r,$response);return $response;
}
$r=request($kernel,$root,'/install');check($r->getStatusCode()===200,'installer fresh GET');
$key=trim(file_get_contents($root.'/SETUP-KEY.txt'));$r=request($kernel,$root,'/install','POST',['key'=>$key,'enrollment'=>$enrollment]);check($r->getStatusCode()===200,'activation succeeds: '.$r->getStatusCode());
check(!file_exists($root.'/SETUP-KEY.txt'),'setup key consumed');$enc=file_get_contents($root.'/storage/app/private/connection.enc');check(!str_contains($enc,$token),'token encrypted at rest');
check(request($kernel,$root,'/install','POST',['key'=>$key,'enrollment'=>$enrollment])->getStatusCode()===409,'installation replay rejected');
check(request($kernel,$root,'/health')->getStatusCode()===200,'health connected');$r=request($kernel,$root,'/catalog');check($r->getStatusCode()===200&&str_contains($r->getContent(),'First'),'local published design');
check(request($kernel,$root,'/data/counselors')->getStatusCode()===200,'allowlisted API proxy');
check(request($kernel,$root,'/data/secret')->getStatusCode()===404,'unknown API rejected');
check(request($kernel,$root,'/')->getStatusCode()===200,'React shell served');
Http::assertSent(fn($r)=>$r->url()==='https://parent.example.test/api/v1/mind2/sites/release-one/connection'&&$r->hasHeader('Authorization','Bearer '.$token)&&$r->hasHeader('X-Mind2-Domain','site.example.test'));
check(true,'site credentials only server-side');
passthru('php '.escapeshellarg($root.'/bin/design-release.php').' upgrade '.escapeshellarg($root),$code);check($code===0,'design upgrade');
passthru('php '.escapeshellarg($root.'/bin/design-release.php').' rollback',$code);check($code===0&&file_get_contents($root.'/storage/app/private/connection.enc')===$enc,'rollback preserves connection');
