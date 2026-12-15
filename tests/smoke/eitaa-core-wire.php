<?php
declare(strict_types=1);
// Synthetic fixtures from EitaaClinetPHP at 1327cf4fb3e01371ae21061fca5035fc139cd042.
require __DIR__.'/../../app/Services/Messengers/EitaaGateway.php';
use Ostaddehdari\EitaaClient\{EitaaClient,CodeChallenge,EitaaRpcException};
use Ostaddehdari\EitaaClient\Transport\BinaryTransport;
use App\Services\Messengers\EitaaGateway;
$count=0;
function eq($a,$b,$label){global $count;if($a!==$b)throw new RuntimeException('FAIL '.$label);$count++;echo "PASS $label\n";}
$t=new class implements BinaryTransport{public array $requests=[];public array $responses=[];public function post(string $body):string{$this->requests[]=bin2hex($body);return hex2bin(array_shift($this->responses));}};
$c=new EitaaClient(12345,str_repeat('a',32),$t);$web='abcdefgh012ij3k__web';
$expected='ed77be7a00000000146162636465666768303132696a336b5f5f776562000000444f2477a60c2b31323032353535303132330000003930000020616161616161616161616161616161616161616161616161616161616161616100000083bebede0000000000000085000000';
foreach(['0225005e06000000a2bb00c0050000000e73796e7468657469632d6861736800e3d31c742d000000','ed77be7a0000000000000000280225005e06000000a2bb00c0050000000e73796e7468657469632d6861736800e3d31c742d00000000000085000000','a1cf72303c1f8b0800000000000003635265886363606058b49be1002b0303035f71655e49466a4966b26e46627106c3e3cb3225ba0c0c0c000947b3f128000000000000','0225005e00000000a2bb00c0050000000e73796e7468657469632d6861736800'] as $i=>$hex){$t->responses=[$hex];$challenge=$c->requestCode('+12025550123',$web);eq($expected,end($t->requests),'request bytes '.$i);eq('synthetic-hash',$challenge->phoneCodeHash,'challenge hash '.$i);eq(5,$challenge->codeLength,'code length '.$i);}
$challenge=new CodeChallenge('+989000000000',$web,'synthetic-hash','app',5,null,null);
$auth='160905cd000000000f73796e7468657469632d746f6b656eb0ecf63f02040000d2040000000000000653616d706c6500';
$t->responses=[$auth];$session=$c->verifyCode($challenge,'01234');eq('synthetic-token',$session->token(),'verify code token');eq('ed77be7a00000000146162636465666768303132696a336b5f5f776562000000208115d5bc0d2b393839303030303030303030000000000000053031323334000000000085000000',end($t->requests),'verify wire bytes');
$t->responses=['bbf9b9c4900100001753455353494f4e5f50415353574f52445f4e4545444544'];try{$c->verifyCode($challenge,'01234');throw new RuntimeException('expected second factor');}catch(EitaaRpcException $e){eq('SESSION_PASSWORD_NEEDED',$e->reason,'second factor required');}
$t->responses=['47b439ca000000000e73796e7468657469632d73616c7400036e657706736563757265000672616e646f6d000000000000000000',$auth];$session=$c->verifyPassword($challenge,'01234','synthetic-password');eq('synthetic-token',$session->token(),'password token');eq('ed77be7a00000000146162636465666768303132696a336b5f5f776562000000481fda8b8920508bfe3418a28254c9e06207394fc02569b8d156ef539ef3d824f81af295214e000000030000000530313233340000102b39382039303020303030203030303000000000000085000000',end($t->requests),'password wire bytes');
$t->responses=['3e2a6ca50100000000000000d20400000100000000000000','792325dc','bbf9b9c4910100000f53455353494f4e5f5245564f4b4544'];eq(true,$c->checkSession($session),'active session');eq(false,$c->checkSession($session),'expired session');eq(false,$c->checkSession($session),'revoked session');
$t->responses=['b5757299'];$c->logout($session);eq('ed77be7a0f73796e7468657469632d746f6b656e146162636465666768303132696a336b5f5f7765620000000440da175700000085000000',end($t->requests),'logout wire bytes');
$g=new EitaaGateway;eq($session->token(),$g->session($g->packSession($session))->token(),'session storage roundtrip');eq($challenge->phoneCodeHash,$g->challenge($g->packChallenge($challenge))->phoneCodeHash,'challenge storage roundtrip');
echo "PASS $count assertions\n";
