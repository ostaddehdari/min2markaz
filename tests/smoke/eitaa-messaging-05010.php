<?php
declare(strict_types=1);
require __DIR__.'/../../app/Services/Messengers/EitaaGateway.php';
require __DIR__.'/../../app/Services/Messengers/MessageTemplates.php';
use Ostaddehdari\EitaaClient\{AuthSession,MessagingClient};
use Ostaddehdari\EitaaClient\Protocol\TlPacket;
use Ostaddehdari\EitaaClient\Transport\BinaryTransport;
use App\Services\Messengers\MessageTemplates as T;
$n=0;function check($a,$b,$label){global $n;if($a!==$b)throw new RuntimeException('FAIL '.$label);++$n;echo "PASS $label\n";}
$t=new class implements BinaryTransport{public array $responses=[];public array $requests=[];public function post(string $body):string{$this->requests[]=$body;return array_shift($this->responses);}};
$s=new AuthSession('+989000000000','abcdefgh012ij3k__web','synthetic-token');$c=new MessagingClient($s,$t,$t,$t);
$phone='+989000000001';$peer=['type'=>'user','id'=>1234,'hash'=>5678];
function user($id,$phone,$flags=17){return pack('VVP',1073147056,$flags,$id).pack('P',5678).TlPacket::bytes(ltrim($phone,'+'));}
function contacts($users,$ids){return pack('VVV',-353862078,0x1cb5c415,count($ids)).implode('',array_map(fn($id)=>pack('VPV',341499403,$id,-1720552011),$ids)).pack('VV',0x1cb5c415,count($users)).implode('',$users);}
$t->responses=[contacts([user(1234,$phone)],[1234])];check($peer,$c->contactForPhone($phone,false),'exact private peer');
$t->responses=[contacts([user(1234,'+989000000002')],[1234])];check(null,$c->contactForPhone($phone,false),'different number rejected');
$t->responses=[contacts([user(1234,$phone),user(1235,$phone)],[1234,1235])];check(null,$c->contactForPhone($phone,false),'ambiguous number rejected');
$t->responses=[contacts([user(1234,$phone)],[1235])];check(null,$c->contactForPhone($phone,false),'noncontact rejected');
$t->responses=[contacts([],[]),pack('VVV',2010127419,0x1cb5c415,1).pack('VPP',-1052885936,1234,0).pack('VVVVVV',0x1cb5c415,0,0x1cb5c415,0,0x1cb5c415,1).user(1234,$phone)];check($peer,$c->contactForPhone($phone,true),'opt-in import resolves exact user');
$t->responses=[pack('V6',-1877614335,2,12,1,1,1700000000)];$c->send($peer,'synthetic message',123);$expected=TlPacket::wrap(pack('VVVPP',1376532592,0,-571955892,1234,5678).TlPacket::bytes('synthetic message').pack('P',123),$s->webId,$s->token());check($expected,end($t->requests),'private send wire bytes');
$t->responses=[pack('V',-484987010)];try{$c->send($peer,'test',123);throw new RuntimeException('expected ambiguity');}catch(UnexpectedValueException){check(true,true,'ambiguous acknowledgement rejected');}
check(true,T::validate('otp','{OTP} {site_name}'),'valid OTP template');check(false,T::validate('otp','{site_name}'),'missing OTP rejected');check(false,T::validate('assessment_single','{message} {OTP}'),'unrelated variable rejected');check('123456 انشا',T::render('otp','{OTP} {site_name}',['OTP'=>'123456','site_name'=>'انشا']),'OTP render');check('https://example.com/ {OTP}',T::render('assessment_single','{message}',['message'=>'https://example.com/ {OTP}','site_name'=>'انشا']),'nonrecursive substitution');
check(false,isset(T::contexts(false)['otp']),'centre cannot configure global OTP');check(true,isset(T::contexts(false)['assessment_bundle']),'bundle context exists');
check('آزمون نمونه https://example.com/test',T::render('assessment_single','{test_name} {link}',['test_name'=>'آزمون نمونه','link'=>'https://example.com/test']),'assessment variables');
check(false,T::validate('assessment_single','{test_name}'),'assessment link cannot be omitted');
check(true,T::validate('assessment_bundle','{bundle_name} {links}'),'bundle variables');
echo "PASS $n assertions\n";
