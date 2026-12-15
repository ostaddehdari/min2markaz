<?php
namespace App\Services\Messengers;
use Ostaddehdari\EitaaClient\{AuthSession,CodeChallenge,EitaaClient};
require_once __DIR__.'/../../Support/Eitaa/Core.php';
final class EitaaGateway {
    // Public web application identity used by the supplied eitaa-notifications 0.3.2
    // (Connection.php). Not an account token or an administrator credential.
    private const DEFAULT_API_ID = 1025907;
    private const DEFAULT_API_HASH = '452b0359b988148995f22ff0f4229750';
    public function defaultCredentials(): array {return ['api_id'=>self::DEFAULT_API_ID,'api_hash'=>self::DEFAULT_API_HASH];}

    public function messaging(AuthSession $s): \Ostaddehdari\EitaaClient\MessagingClient {return new \Ostaddehdari\EitaaClient\MessagingClient($s,new \Ostaddehdari\EitaaClient\Transport\CurlTransport('api',4));}
    public function client(#[\SensitiveParameter] array $credentials, ?\Ostaddehdari\EitaaClient\Transport\BinaryTransport $transport=null):EitaaClient {
        return new EitaaClient((int)$credentials['api_id'],$credentials['api_hash'],$transport??new \Ostaddehdari\EitaaClient\Transport\CurlTransport());
    }
    public function packChallenge(CodeChallenge $c):array{return ['phone'=>$c->phone,'web_id'=>$c->webId,'hash'=>base64_encode($c->phoneCodeHash),'delivery'=>$c->delivery,'length'=>$c->codeLength,'next'=>$c->nextDelivery,'timeout'=>$c->resendTimeout];}
    public function challenge(#[\SensitiveParameter] array $p):CodeChallenge{return new CodeChallenge($p['phone'],$p['web_id'],base64_decode($p['hash'],true),$p['delivery'],$p['length'],$p['next'],$p['timeout']);}
    public function packSession(AuthSession $s):array{return ['phone'=>$s->phone,'web_id'=>$s->webId,'token'=>base64_encode($s->token())];}
    public function session(#[\SensitiveParameter] array $s):AuthSession{return new AuthSession($s['phone'],$s['web_id'],base64_decode($s['token'],true));}
}
