<?php
namespace App\Services;

use InvalidArgumentException;

/** Small, bounded interpreter. User text is never passed to PHP/JS/SQL execution. */
class ReportScript
{
    private array $tokens=[];
    private int $pos=0, $depth=0, $steps=0, $line=1, $calls=0;
    private array $tables=[], $outputs=[], $trace=[];
    private const MAX_ROWS=2000;

    public function compile(string $code): array
    {
        if(mb_strlen($code)>30000)$this->fail('اسکریپت حداکثر ۳۰ هزار نویسه است.');
        $this->tokens=[];$this->pos=0;$this->depth=0;$offset=0;$line=1;
        $pattern='~\G(\s+|//[^\n]*|/\*.*?\*/)|\G("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?|[A-Za-z_$][A-Za-z0-9_$]*|===|!==|=>|\?\.|\?\?|&&|\|\||<=|>=|==|!=|\.\.\.|[{}\[\]().,;:?+*/%<>!=\-])~s';
        while($offset<strlen($code)){
            if(!preg_match($pattern,$code,$m,0,$offset)){ $this->line=$line;$this->fail('نویسه یا ساختار شناخته‌نشده.'); }
            $skip=isset($m[1])&&$m[1]!=='';
            if(!$skip)$this->tokens[]=['v'=>$m[2],'line'=>$line];
            $line+=substr_count($m[0],"\n");$offset+=strlen($m[0]);
            if(count($this->tokens)>10000)$this->fail('اسکریپت بیش از حد پیچیده است.');
        }
        $out=[];while($this->peek()!==null)$out[]=$this->statement();return $out;
    }
    public function run(string $code,array $tables=[],array $inputs=[]): array
    {
        $ast=$this->compile($code);$this->tables=$tables;$this->outputs=[];$this->trace=[];$this->steps=0;$this->calls=0;
        $env=['inputs'=>$inputs];$started=microtime(true);$this->statements($ast,$env);
        $this->safeValue($this->outputs);
        return ['variables'=>$this->outputs,'tables'=>$this->tables,'trace'=>$this->trace,'steps'=>$this->steps,'duration_ms'=>round((microtime(true)-$started)*1000,2)];
    }
    public function expression(string $code,array $values): mixed
    {
        $r=$this->run('emit("result", '.$code.');',[], $values);
        return $r['variables']['result']??null;
    }
    private function peek(int $delta=0): ?string {return $this->tokens[$this->pos+$delta]['v']??null;}
    private function take(): string {$t=$this->tokens[$this->pos++]??null;if(!$t)$this->fail('کد ناقص است.');$this->line=$t['line'];return $t['v'];}
    private function accept(string $v): bool {if($this->peek()===$v){$this->take();return true;}return false;}
    private function expect(string $v): void {if(!$this->accept($v))$this->fail('انتظار «'.$v.'».');}
    private function name(): string {$v=$this->take();if(!preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/',$v)||in_array($v,['__proto__','constructor','prototype'],true))$this->fail('نام مجاز نیست.');return $v;}
    private function fail(string $message): never {throw new InvalidArgumentException('خط '.$this->line.': '.$message);}
    private function tick(): void {if(++$this->steps>100000)$this->fail('سقف عملیات گزارش پر شده است. داده یا حلقه را محدود کنید.');}
    private function statement(): array
    {
        if(++$this->depth>60)$this->fail('عمق کد بیش از حد است.');
        try{return $this->parseStatement();}finally{$this->depth--;}
    }
    private function parseStatement(): array
    {
        $line=$this->tokens[$this->pos]['line']??$this->line;
        if($this->accept(';'))return ['empty',$line];
        if($this->accept('{')){$list=[];while($this->peek()!=='}'&&$this->peek()!==null)$list[]=$this->statement();$this->expect('}');return ['block',$line,$list];}
        if(in_array($this->peek(),['let','const'],true)){$this->take();$name=$this->name();$this->expect('=');$e=$this->expr();$this->accept(';');return ['let',$line,$name,$e];}
        if($this->accept('function')){$name=$this->name();$this->expect('(');$params=$this->params();$this->expect(')');$body=$this->statement();if($body[0]!=='block')$this->fail('بدنه تابع لازم است.');return ['function',$line,$name,$params,$body];}
        if($this->accept('if')){$this->expect('(');$cond=$this->expr();$this->expect(')');$yes=$this->statement();$no=$this->accept('else')?$this->statement():null;return ['if',$line,$cond,$yes,$no];}
        if($this->accept('for')){$this->expect('(');if(!in_array($this->take(),['let','const'],true))$this->fail('از for (let item of rows) استفاده کنید.');$name=$this->name();$this->expect('of');$e=$this->expr();$this->expect(')');return ['for',$line,$name,$e,$this->statement()];}
        if($this->accept('return')){$e=in_array($this->peek(),[';', '}'],true)?['literal',null]:$this->expr();$this->accept(';');return ['return',$line,$e];}
        if(preg_match('/^[A-Za-z_$]/',$this->peek()??'')&&$this->peek(1)==='='){$name=$this->name();$this->expect('=');$e=$this->expr();$this->accept(';');return ['set',$line,$name,$e];}
        $e=$this->expr();$this->accept(';');return ['expression',$line,$e];
    }
    private function params(): array {$out=[];if($this->peek()!==')'){do{$out[]=$this->name();}while($this->accept(','));}if(count($out)>10||count($out)!==count(array_unique($out)))$this->fail('پارامتر تابع معتبر نیست.');return $out;}
    private function expr(int $min=0): array
    {
        if(++$this->depth>60)$this->fail('عمق کد بیش از حد است.');$t=$this->take();
        if(in_array($t,['!','-','+'],true))$n=['unary',$t,$this->expr(9)];
        elseif($t==='('){
            $start=$this->pos;$probe=$start;
            while(isset($this->tokens[$probe])&&preg_match('/^(?:[A-Za-z_$][A-Za-z0-9_$]*|,)$/',$this->tokens[$probe]['v']))$probe++;
            if(($this->tokens[$probe]['v']??null)===')'&&($this->tokens[$probe+1]['v']??null)==='=>'){$params=$this->params();$this->expect(')');$this->expect('=>');$n=['lambda',$params,$this->peek()==='{'?$this->statement():['return',$this->line,$this->expr()]];}
            else{$n=$this->expr();$this->expect(')');}
        }
        elseif($t==='['){$items=[];if($this->peek()!==']'){do{if($this->peek()===']')break;$spread=$this->accept('...');$items[]=[$spread,$this->expr()];}while($this->accept(','));}$this->expect(']');$n=['array',$items];}
        elseif($t==='{'){$items=[];if($this->peek()!=='}'){do{if($this->peek()==='}')break;$k=$this->take();if($k[0]==='"'||$k[0]==="'")$k=$this->string($k);elseif(!preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/',$k))$this->fail('کلید آبجکت معتبر نیست.');$this->expect(':');$items[]=[$k,$this->expr()];}while($this->accept(','));}$this->expect('}');$n=['object',$items];}
        elseif($t[0]==='"'||$t[0]==="'")$n=['literal',$this->string($t)];
        elseif(is_numeric($t))$n=['literal',(float)$t];
        elseif(in_array($t,['true','false','null'],true))$n=['literal',match($t){'true'=>true,'false'=>false,default=>null}];
        elseif(preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/',$t)){
            if($this->accept('=>'))$n=['lambda',[$t],$this->peek()==='{'?$this->statement():['return',$this->line,$this->expr()]];
            else $n=['id',$t];
        }else $this->fail('عبارت معتبر نیست.');
        while(true){
            if($this->accept('(')){$args=[];if($this->peek()!==')'){do{$args[]=$this->expr();}while($this->accept(','));}$this->expect(')');$n=['call',$n,$args];continue;}
            if(in_array($this->peek(),['.','?.'],true)){$this->take();$n=['member',$n,['literal',$this->name()]];continue;}
            if($this->accept('[')){$key=$this->expr();$this->expect(']');$n=['member',$n,$key];continue;}
            break;
        }
        $prec=['??'=>1,'||'=>2,'&&'=>3,'==='=>4,'!=='=>4,'=='=>4,'!='=>4,'>'=>5,'<'=>5,'>='=>5,'<='=>5,'+'=>6,'-'=>6,'*'=>7,'/'=>7,'%'=>7];
        while(isset($prec[$op=$this->peek()??''])&&$prec[$op]>=$min){$this->take();$n=['binary',$op,$n,$this->expr($prec[$op]+1)];}
        if($min===0&&$this->accept('?')){$yes=$this->expr();$this->expect(':');$n=['ternary',$n,$yes,$this->expr()];}
        $this->depth--;return $n;
    }
    private function string(string $v): string
    {
        $body=substr($v,1,-1);
        if($v[0]==='"'){try{return json_decode($v,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){$this->fail('رشته JSON معتبر نیست.');}}
        return str_replace(["\\'",'\\n','\\t','\\\\'],["'","\n","\t",'\\'],$body);
    }
    private function statements(array $list,array &$env): ?array {foreach($list as $s){$r=$this->execute($s,$env);if($r!==null)return $r;}return null;}
    private function execute(array $s,array &$env): ?array
    {
        $this->tick();$this->line=$s[1];
        switch($s[0]){
            case 'block':return $this->statements($s[2],$env);
            case 'let':case 'set':if($s[0]==='set'&&!array_key_exists($s[2],$env))$this->fail('متغیر تعریف نشده: '.$s[2]);$env[$s[2]]=$this->value($s[3],$env);break;
            case 'function':$env[$s[2]]=(object)['params'=>$s[3],'body'=>$s[4],'env'=>$env];break;
            case 'if':$branch=$this->value($s[2],$env)?$s[3]:$s[4];if($branch)return $this->execute($branch,$env);break;
            case 'for':$rows=$this->value($s[3],$env);if(!is_array($rows)||count($rows)>self::MAX_ROWS)$this->fail('حلقه فقط روی آرایه حداکثر ۲۰۰۰ عضوی مجاز است.');foreach($rows as $row){$env[$s[2]]=$row;$r=$this->execute($s[4],$env);if($r!==null)return $r;}break;
            case 'return':return ['return',$this->value($s[2],$env)];
            case 'expression':$this->value($s[2],$env);break;
        }return null;
    }
    private function invoke(object $fn,array $args): mixed
    {
        if(++$this->calls>25)$this->fail('عمق فراخوانی تابع بیش از حد است.');$env=$fn->env;foreach($fn->params as $i=>$p)$env[$p]=$args[$i]??null;
        $r=$this->execute($fn->body,$env);$this->calls--;return $r[1]??null;
    }
    private function value(array $n,array &$env): mixed
    {
        $this->tick();switch($n[0]){
            case 'literal':return $n[1];
            case 'id':if(!array_key_exists($n[1],$env))$this->fail('متغیر تعریف نشده: '.$n[1]);return $env[$n[1]];
            case 'member':$v=$this->value($n[1],$env);$k=$this->value($n[2],$env);if(!is_scalar($k))$this->fail('کلید نامعتبر.');if($k==='length')return is_array($v)?count($v):(is_string($v)?mb_strlen($v):null);return is_array($v)?($v[$k]??null):null;
            case 'array':$a=[];foreach($n[1] as [$spread,$v]){$v=$this->value($v,$env);if($spread){if(!is_array($v))$this->fail('گسترش فقط برای آرایه مجاز است.');$a=array_merge($a,array_values($v));}else $a[]=$v;if(count($a)>self::MAX_ROWS)$this->fail('آرایه بیش از حد بزرگ است.');}return $a;
            case 'object':$a=[];foreach($n[1] as [$k,$v])$a[$k]=$this->value($v,$env);return $a;
            case 'lambda':return (object)['params'=>$n[1],'body'=>$n[2],'env'=>$env];
            case 'unary':$v=$this->value($n[2],$env);return $n[1]==='!'?!$v:($n[1]==='-'?-1:1)*$this->numeric($v);
            case 'ternary':return $this->value($n[$this->value($n[1],$env)?2:3],$env);
            case 'binary':
                $a=$this->value($n[2],$env);$op=$n[1];if($op==='&&')return $a?$this->value($n[3],$env):$a;if($op==='||')return $a?:$this->value($n[3],$env);if($op==='??')return $a??$this->value($n[3],$env);$b=$this->value($n[3],$env);
                if($op==='+'&&(is_string($a)||is_string($b))){$v=$this->text($a).$this->text($b);if(strlen($v)>30000)$this->fail('متن خروجی طولانی است.');return $v;}
                if(in_array($op,['+','-','*','/','%'],true)){$a=$this->numeric($a);$b=$this->numeric($b);if(in_array($op,['/','%'],true)&&abs($b)<1e-12)$this->fail('تقسیم بر صفر.');$v=match($op){'+'=>$a+$b,'-'=>$a-$b,'*'=>$a*$b,'/'=>$a/$b,'%'=>fmod($a,$b)};if(!is_finite($v)||abs($v)>1e12)$this->fail('عدد خارج از محدوده.');return $v;}
                return $this->compare($a,$op,$b);
            case 'call':
                $args=[];foreach($n[2] as $arg)$args[]=$this->value($arg,$env);
                if($n[1][0]==='id'){$name=$n[1][1];if(isset($env[$name])&&is_object($env[$name]))return $this->invoke($env[$name],$args);return $this->builtin($name,$args);}
                if($n[1][0]==='member'){
                    $rows=$this->value($n[1][1],$env);$method=$this->value($n[1][2],$env);
                    if($method==='includes'&&(is_array($rows)||is_string($rows)))return is_array($rows)?in_array($args[0]??null,$rows,true):str_contains($rows,(string)($args[0]??''));
                    if($method==='join'&&is_array($rows))return implode((string)($args[0]??','),array_map(fn($v)=>$this->text($v),$rows));
                    if($method==='slice'&&is_array($rows)){$count=count($rows);$from=(int)($args[0]??0);if($from<0)$from=max(0,$count+$from);$to=(int)($args[1]??$count);if($to<0)$to=max(0,$count+$to);return array_slice(array_values($rows),$from,max(0,$to-$from));}
                    if($method==='reduce'&&is_array($rows)&&isset($args[0])&&is_object($args[0])){$list=array_values($rows);$hasInitial=count($args)>=2;if(!$hasInitial&&!$list)$this->fail('reduce روی آرایه خالی به مقدار اولیه نیاز دارد.');$result=$hasInitial?$args[1]:array_shift($list);foreach($list as $i=>$row){$this->tick();$result=$this->invoke($args[0],[$result,$row,$hasInitial?$i:$i+1]);}return $result;}
                    if(!is_array($rows)||!in_array($method,['map','filter','find','every','some'],true)||!isset($args[0])||!is_object($args[0]))$this->fail('متد مجاز نیست.');
                    $out=[];foreach(array_values($rows) as $i=>$row){$this->tick();$v=$this->invoke($args[0],[$row,$i]);if($method==='find'&&$v)return $row;if($method==='some'&&$v)return true;if($method==='every'&&!$v)return false;if($method==='map')$out[]=$v;if($method==='filter'&&$v)$out[]=$row;}return match($method){'find'=>null,'some'=>false,'every'=>true,default=>$out};
                }$this->fail('فراخوانی مجاز نیست.');
        }$this->fail('عبارت نامعتبر.');
    }
    private function numeric(mixed $v): float {if(!is_numeric($v))$this->fail('داده عددی موجود نیست.');return (float)$v;}
    private function text(mixed $v): string {return is_scalar($v)?(string)$v:($v===null?'':json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
    private function compare(mixed $a,string $op,mixed $b): bool
    {
        // Numeric PHP values (int/float) are one report-language number type; null never equals zero.
        $eq=$a===$b||(is_numeric($a)&&is_numeric($b)&&$a!==null&&$b!==null&&(float)$a===(float)$b);
        return match($op){'=','==','==='=>$eq,'!=','!==','<>'=>!$eq,'>'=>$a!==null&&$b!==null&&$a>$b,'<'=>$a!==null&&$b!==null&&$a<$b,'>='=>$a!==null&&$b!==null&&$a>=$b,'<='=>$a!==null&&$b!==null&&$a<=$b,'in'=>is_array($b)&&in_array($a,$b,true),'contains'=>is_scalar($a)&&is_scalar($b)&&str_contains((string)$a,(string)$b),default=>throw new InvalidArgumentException('عملگر شرط شناخته نشد: '.$op)};
    }
    private function matches(array $row,mixed $where,int $depth=0): bool
    {
        $this->tick();if($depth>20)$this->fail('عمق شروط بیش از حد است.');if(!$where)return true;if(!is_array($where))$this->fail('شروط جدول باید آرایه باشند.');
        if(isset($where['and'])){foreach($where['and'] as $c)if(!$this->matches($row,$c,$depth+1))return false;return true;}
        if(isset($where['or'])){foreach($where['or'] as $c)if($this->matches($row,$c,$depth+1))return true;return false;}
        if(isset($where[0])&&is_string($where[0])){if(!array_key_exists($where[0],$row))$this->fail('ستون شرط موجود نیست: '.$where[0]);return count($where)>=3?$this->compare($row[$where[0]],(string)$where[1],$where[2]):$this->compare($row[$where[0]],'=',$where[1]??null);}
        $out=null;foreach($where as $c){if(!is_array($c))$this->fail('شرط معتبر نیست.');$connector=strtolower((string)($c[2]??'and'));if(count($c)===3&&in_array($connector,['and','or'],true))$c=[$c[0],'=',$c[1]];else $connector='and';$v=$this->matches($row,$c,$depth+1);$out=$out===null?$v:($connector==='or'?($out||$v):($out&&$v));}return $out??true;
    }
    private function rows(mixed $table): array {if(is_string($table)){if(!array_key_exists($table,$this->tables))$this->fail('جدول مجاز یافت نشد: '.$table);return $this->tables[$table];}if(!is_array($table))$this->fail('جدول معتبر نیست.');$this->safeValue($table);return $table;}
    private function query(mixed $table,mixed $options=[]): array
    {
        $rows=$this->rows($table);$options??=[];if(!is_array($options))$this->fail('تنظیمات جدول معتبر نیست.');if(isset($options['select'])&&!is_array($options['select']))$this->fail('ستون‌های انتخابی باید آرایه باشند.');if(isset($options['orderBy'])&&!is_array($options['orderBy']))$this->fail('ترتیب باید آرایه باشد.');if(!is_array($options))$this->fail('تنظیمات جدول معتبر نیست.');$where=$options['where']??(array_is_list($options)?$options:[]);
        if($rows){$keys=array_keys($rows[0]);foreach($options['select']??[] as $key)if(!is_string($key)||!in_array($key,$keys,true))$this->fail('ستون انتخابی نامعتبر یا ناموجود است.');foreach($options['orderBy']??[] as $order)if(is_array($order)&&!in_array($order[0]??null,$keys,true))$this->fail('ستون مرتب‌سازی موجود نیست.');}
        $rows=array_values(array_filter($rows,function($row)use($where){if(!is_array($row))$this->fail('هر ردیف جدول باید آبجکت باشد.');return $this->matches($row,$where);}));
        if(!empty($options['orderBy'])){foreach($options['orderBy'] as $order)if(!is_array($order)||!isset($order[0])||!in_array(strtolower($order[1]??'asc'),['asc','desc'],true))$this->fail('ترتیب جدول معتبر نیست.');usort($rows,function($a,$b)use($options){$this->tick();foreach($options['orderBy'] as [$key,$dir]){$v=($a[$key]??null)<=>($b[$key]??null);if($v)return strtolower($dir)==='desc'?-$v:$v;}return 0;});}
        $rows=array_slice($rows,0,max(0,min(self::MAX_ROWS,(int)($options['limit']??self::MAX_ROWS))));
        if(isset($options['select'])){if(!is_array($options['select']))$this->fail('ستون‌ها باید آرایه باشند.');$rows=array_map(fn($r)=>array_intersect_key($r,array_fill_keys($options['select'],true)),$rows);}return $rows;
    }
    private function safeValue(mixed $v): void {$check=function($x,$d=0)use(&$check){if($d>30||is_object($x))$this->fail('تابع یا داده عمیق قابل انتشار نیست.');if(is_float($x)&&(!is_finite($x)||abs($x)>1e12))$this->fail('عدد خروجی معتبر نیست.');if(is_array($x))foreach($x as $y)$check($y,$d+1);};$check($v);try{$json=json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}catch(\Throwable){$this->fail('خروجی قابل ذخیره نیست.');}if(strlen($json)>1500000)$this->fail('حجم خروجی بیش از حد است.');}
    private function builtin(string $name,array $a): mixed
    {
        try{return $this->executeBuiltin($name,$a);}
        catch(\TypeError|\ValueError|\ArithmeticError $e){$this->fail('نوع یا تعداد ورودی‌های تابع '.$name.' معتبر نیست.');}
    }
    private function executeBuiltin(string $name,array $a): mixed
    {
        $this->tick();
        if(in_array($name,['emit','varSet'],true)){$key=$a[0]??'';if(!is_string($key)||!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,40}$/',$key))$this->fail('نام خروجی معتبر نیست.');$this->safeValue($a[1]??null);$this->outputs[$key]=$a[1]??null;if(count($this->outputs)>100)$this->fail('حداکثر ۱۰۰ خروجی مجاز است.');$this->trace[]=['line'=>$this->line,'name'=>$key,'type'=>get_debug_type($a[1]??null),'items'=>is_array($a[1]??null)?count($a[1]):null];return $a[1]??null;}
        if($name==='tbl'||$name==='tblOne'||$name==='tblExists'||$name==='tblCount'){$rows=$this->query($a[0]??null,$a[1]??[]);return match($name){'tblOne'=>$rows[0]??null,'tblExists'=>(bool)$rows,'tblCount'=>count($rows),default=>$rows};}
        if(in_array($name,['tblSum','tblAvg','tblMin','tblMax'],true)){$rows=$this->query($a[0]??null,$a[2]??[]);$nums=array_values(array_filter(array_column($rows,(string)($a[1]??'')),'is_numeric'));if(!$nums)return null;return match($name){'tblSum'=>array_sum($nums),'tblAvg'=>array_sum($nums)/count($nums),'tblMin'=>min($nums),'tblMax'=>max($nums)};}
        if($name==='tblCreate'){$key=$a[0]??'';$rows=$a[1]??null;if(!is_string($key)||!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,40}$/',$key)||array_key_exists($key,$this->tables))$this->fail('نام جدول محاسباتی تکراری یا نامعتبر است.');if(!is_array($rows)||count($rows)>self::MAX_ROWS)$this->fail('جدول محاسباتی نامعتبر است.');foreach($rows as $r)if(!is_array($r))$this->fail('ردیف جدول باید آبجکت باشد.');$this->safeValue($rows);$this->tables[$key]=array_values($rows);return $rows;}
        if($name==='tblJoin'){
            $left=$this->rows($a[0]??null);$right=$this->rows($a[1]??null);$lk=$a[2]??'';$rk=$a[3]??'';$type=$a[4]??'left';if(!in_array($type,['left','inner'],true))$this->fail('اتصال فقط left یا inner است.');$out=[];foreach($left as $row)if(!is_array($row)||!array_key_exists($lk,$row))$this->fail('کلید اتصال چپ موجود نیست.');foreach($right as $row)if(!is_array($row)||!array_key_exists($rk,$row))$this->fail('کلید اتصال راست موجود نیست.');$rightKeys=array_unique(array_merge(...array_map('array_keys',$right?:[[]])));
            foreach($left as $l){$found=false;foreach($right as $r){$this->tick();if(isset($l[$lk],$r[$rk])&&$this->compare($l[$lk],'=',$r[$rk])){$found=true;$out[]=$this->mergeRow($l,$r,$rightKeys);if(count($out)>self::MAX_ROWS)$this->fail('خروجی اتصال بیش از ۲۰۰۰ ردیف است.');}}if(!$found&&$type==='left')$out[]=$this->mergeRow($l,[],$rightKeys);}return $out;
        }
        if($name==='tblUnion'){$out=array_merge($this->rows($a[0]??null),$this->rows($a[1]??null));if(count($out)>self::MAX_ROWS)$this->fail('خروجی ترکیب بیش از ۲۰۰۰ ردیف است.');return $out;}
        if($name==='tblUnpivot'){$rows=$this->rows($a[0]??null);$keys=$a[1]??[];if(!is_array($keys)||count($keys)>40)$this->fail('ستون‌های Unpivot معتبر نیستند.');$out=[];foreach($rows as $r)foreach($keys as $key){$this->tick();$out[]=array_diff_key($r,array_fill_keys($keys,true))+['field'=>$key,'value'=>$r[$key]??null];if(count($out)>self::MAX_ROWS)$this->fail('خروجی Unpivot بیش از ۲۰۰۰ ردیف است.');}return $out;}
        if($name==='tblPivot'){$rows=$this->rows($a[0]??null);$index=$a[1]??'';$column=$a[2]??'';$value=$a[3]??'';$groups=[];$keys=[];foreach($rows as $r){$this->tick();if(!array_key_exists($index,$r)||!is_scalar($r[$column]??null))$this->fail('ستون Pivot موجود نیست.');$id=json_encode($r[$index]);$key=(string)$r[$column];if($key===$index)$this->fail('عنوان ستون Pivot با کلید ردیف تداخل دارد.');$keys[$key]=true;if(count($keys)>40)$this->fail('حداکثر ۴۰ ستون Pivot مجاز است.');$groups[$id]??=[$index=>$r[$index]];$v=$r[$value]??null;if($v!==null)$groups[$id][$key]=($groups[$id][$key]??0)+$this->numeric($v);}return array_values(array_map(fn($r)=>$r+array_fill_keys(array_keys($keys),null),$groups));}
        if($name==='tblGroup'){$rows=$this->rows($a[0]??null);$keys=is_array($a[1]??null)?$a[1]:[(string)($a[1]??'')];$value=$a[2]??null;$groups=[];foreach($rows as $r){$this->tick();$group=array_intersect_key($r,array_fill_keys($keys,true));$key=json_encode($group);$groups[$key]??=['row'=>$group,'values'=>[],'count'=>0];$groups[$key]['count']++;if($value!==null&&is_numeric($r[$value]??null))$groups[$key]['values'][]=(float)$r[$value];}return array_values(array_map(fn($g)=>$g['row']+['count'=>$g['count'],'sum'=>$g['values']?array_sum($g['values']):null,'avg'=>$g['values']?array_sum($g['values'])/count($g['values']):null,'min'=>$g['values']?min($g['values']):null,'max'=>$g['values']?max($g['values']):null],$groups));}
        if(in_array($name,['sum','avg','min','max','stdev','percentile','median'],true)){$nums=array_map(fn($v)=>$this->numeric($v),is_array($a[0]??null)?$a[0]:$a);if(!$nums)return null;sort($nums);$avg=array_sum($nums)/count($nums);if($name==='stdev')return count($nums)<2?null:sqrt(array_sum(array_map(fn($v)=>($v-$avg)**2,$nums))/(count($nums)-1));if($name==='median'||$name==='percentile'){$p=$name==='median'?50:$this->numeric($a[1]??50);if($p<0||$p>100)$this->fail('صدک باید بین ۰ تا ۱۰۰ باشد.');$i=(count($nums)-1)*$p/100;$lo=(int)floor($i);return $nums[$lo]+($nums[(int)ceil($i)]-$nums[$lo])*($i-$lo);}return match($name){'sum'=>array_sum($nums),'avg'=>$avg,'min'=>min($nums),'max'=>max($nums)};}
        if($name==='abs')return abs($this->numeric($a[0]??null));
        if($name==='sqrt'){$v=$this->numeric($a[0]??null);if($v<0)$this->fail('ریشه عدد منفی مجاز نیست.');return sqrt($v);}
        if($name==='pow'){$x=$this->numeric($a[0]??null);$y=$this->numeric($a[1]??null);if(abs($y)>1000)$this->fail('توان بیش از حد مجاز است.');$v=$x**$y;if(!is_finite($v)||abs($v)>1e12)$this->fail('نتیجه توان خارج از محدوده است.');return $v;}
        if($name==='rank'){$nums=array_map(fn($v)=>$this->numeric($v),$a[1]??[]);$value=$this->numeric($a[0]??null);$rank=1;foreach($nums as $v)if($v>$value)$rank++;return $rank;}
        if($name==='dateDiff'){$dates=[];foreach(array_slice($a,0,2) as $v){if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))$this->fail('تاریخ برای dateDiff باید YYYY-MM-DD معتبر باشد.');$dates[]=new \DateTimeImmutable($v,new \DateTimeZone('UTC'));}if(count($dates)!==2)$this->fail('دو تاریخ لازم است.');return (int)$dates[0]->diff($dates[1])->format('%r%a');}
        if($name==='zscore'){$sd=$this->numeric($a[2]??null);if($sd<=0)$this->fail('انحراف معیار مرجع باید مثبت باشد.');return ($this->numeric($a[0]??null)-$this->numeric($a[1]??null))/$sd;}
        if($name==='correlation'){$x=$a[0]??[];$y=$a[1]??[];if(!is_array($x)||!is_array($y)||count($x)!==count($y)||count($x)<2)$this->fail('همبستگی به دو آرایه هم‌اندازه با حداقل دو مقدار نیاز دارد.');$x=array_map(fn($v)=>$this->numeric($v),$x);$y=array_map(fn($v)=>$this->numeric($v),$y);$mx=array_sum($x)/count($x);$my=array_sum($y)/count($y);$sum=0;$sx=0;$sy=0;foreach($x as $i=>$v){$this->tick();$dx=$v-$mx;$dy=$y[$i]-$my;$sum+=$dx*$dy;$sx+=$dx*$dx;$sy+=$dy*$dy;}return $sx*$sy>0?$sum/sqrt($sx*$sy):null;}
        if($name==='round')return round($this->numeric($a[0]??null),max(0,min(6,(int)($a[1]??0))));
        if($name==='coalesce'){foreach($a as $v)if($v!==null)return $v;return null;}
        if($name==='number'){return is_numeric($a[0]??null)?(float)$a[0]:null;}
        if($name==='text')return $this->text($a[0]??null);
        $this->fail('تابع مجاز یافت نشد: '.$name);
    }
    private function mergeRow(array $l,array $r,array $keys): array {foreach($keys as $k){$out=$k;while(array_key_exists($out,$l))$out='right_'.$out;$l[$out]=$r[$k]??null;}return $l;}
}
