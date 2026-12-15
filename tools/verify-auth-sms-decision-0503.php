<?php
/** Regression of real AuthSmsScope::decision; isolated model doubles, no DB/network. */
namespace App\Models {
    class Rows {
        public function __construct(private array $rows){}
        public function count(){return count($this->rows);}
        public function isEmpty(){return !$this->rows;}
        public function isNotEmpty(){return !!$this->rows;}
        public function first(){return reset($this->rows)?:null;}
        public function contains($fn){foreach($this->rows as $r)if($fn($r))return true;return false;}
        public function pluck($k){return new self(array_map(fn($r)=>$r->$k,$this->rows));}
        public function filter(){return new self(array_filter($this->rows));}
        public function map($fn){return new self(array_map($fn,$this->rows));}
        public function unique(){return new self(array_unique($this->rows));}
        public function values(){return new self(array_values($this->rows));}
        public function with($ignored){return $this;}
        public function get(){return $this;}
    }
    class Query {
        public function __construct(private array $rows){}
        public function whereRaw($q,$bindings){return $this;}
        public function limit($n){$this->rows=array_slice($this->rows,0,$n);return $this;}
        public function get(){return new Rows($this->rows);}
        public function where($a,$b){return $this;}
        public function exists(){return !!$this->rows;}
    }
    class User {
        public const GLOBAL_CREDENTIAL_PERMISSION='global';
        public static array $matches=[];
        public function __construct(public int $id,public string $phone,public ?int $centre_id=1,public bool $active=true,public bool $global=false,public array $roles=[]){ }
        public static function withTrashed(){return new Query(self::$matches);}
        public function isActive(){return $this->active;}
        public function isSuperAdmin(){return $this->global;}
        public function hasPermission($p){return false;}
        public function roleAssignments(){return new Rows($this->roles);}
    }
    class Centre {public static function whereKey($id){return new Query($id===1?[1]:[]);}}
    class AuthSmsSetting {
        public static ?self $local=null;public static ?self $global=null;
        public function __construct(public bool $enabled=true,public bool $registration_enabled=false){}
        public static function current(){return self::$global??new self(false);}
        public static function forCentre($id){return self::$local;}
        public function resolved(){return $this;}
        public function ready(){return $this->enabled;}
    }
}
namespace {
    use App\Models\{User,AuthSmsSetting};use App\Services\AuthSmsScope;
    // Exactly like Laravel's error handler, treat PHP warnings as exceptions.
    set_error_handler(static function($level,$message,$file,$line){throw new \ErrorException($message,0,$level,$file,$line);});
    $base=$argv[1]??dirname(__DIR__);
    require $base.'/app/Support/PhoneNormalizer.php';require $base.'/app/Services/AuthSmsScope.php';
    function check($ok,$message){if(!$ok)throw new \RuntimeException($message);}
    function role($centre=1,$scope='centre'){return (object)['centre_id'=>$centre,'role'=>(object)['is_active'=>true,'scope'=>$scope,'slug'=>'manager']];}
    function expect($phone,$centre,$reason,$user,$settings){$r=AuthSmsScope::decision($phone,$centre);check(array_key_exists('user',$r),'user key missing');check($r['user']===$user,'wrong user');check($r['reason']===$reason,'wrong reason: '.$r['reason']);check($r['settings']===$settings,'wrong settings');echo "PASS $reason\n";}
    $phone='09123456789';$local=AuthSmsSetting::$local=new AuthSmsSetting; $global=AuthSmsSetting::$global=new AuthSmsSetting;
    $u=new User(17,$phone,1,true,false,[role()]);User::$matches=[$u];
    expect($phone,null,'centre_ready',$u,$local);
    expect($phone,2,'centre_ready',$u,$local); // Existing user must not be steered by caller centre.
    $u->phone='+۹۸۹۱۲۳۴۵۶۷۸۹';expect($phone,null,'centre_ready',$u,$local);
    $u->active=false;expect($phone,null,'inactive',$u,null);$u->active=true;
    $u->roles=[];expect($phone,null,'no_role',$u,null);$u->roles=[role()];
    $u->global=true;expect($phone,null,'global_ready',$u,$global);$u->global=false;
    $u->roles=[role(),role(2)];expect($phone,null,'global_ready',$u,$global);$u->roles=[role()];
    User::$matches=[$u,clone $u];expect($phone,null,'ambiguous_phone',null,null);
    User::$matches=[];expect($phone,1,'registration_disabled',null,null);
    $local->registration_enabled=true;expect($phone,1,'centre_ready',null,$local);
    expect('invalid',null,'invalid_phone',null,null);
    echo "PASS all decision regression cases (model doubles; not an integration test)\n";
}
