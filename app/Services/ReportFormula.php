<?php
namespace App\Services;
use InvalidArgumentException;
/** Bounded arithmetic AST. No PHP, JavaScript, SQL or template evaluation. */
class ReportFormula
{
 private array $tokens=[];
 private int $cursor=0;
 private int $depth=0;
 public function references(string $formula): array {preg_match_all('/\{([A-Za-z][A-Za-z0-9_.]*)\}/',$formula,$m);return array_unique($m[1]);}
 public function evaluate(string $formula,array $values=[]): float {
    if(strlen($formula)>4000)throw new InvalidArgumentException('فرمول بیش از حد طولانی است.');$this->tokens=[];$this->cursor=0;$this->depth=0;$offset=0;
    while($offset<strlen($formula)){
        if(!preg_match('/\G\s*(\{[A-Za-z][A-Za-z0-9_.]*\}|(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?|[A-Za-z]+|<=|>=|==|!=|[+\-*\/^(),<>])/',$formula,$m,0,$offset)){if(trim(substr($formula,$offset))==='')break;throw new InvalidArgumentException('نویسه ناشناخته در فرمول.');}
        $this->tokens[]=$m[1];$offset+=strlen($m[0]);if(count($this->tokens)>512)throw new InvalidArgumentException('فرمول بیش از حد پیچیده است.');
    }
    $ast=$this->parse();if($this->cursor!==count($this->tokens))throw new InvalidArgumentException('ساختار فرمول کامل نیست.');$result=$this->value($ast,$values);
    if(!is_finite($result)||abs($result)>1e12)throw new InvalidArgumentException('نتیجه فرمول خارج از محدوده است.');return round($result,6);
 }
 private function parse(int $minimum=0): array {
    if(++$this->depth>40)throw new InvalidArgumentException('عمق فرمول بیش از حد است.');$token=$this->tokens[$this->cursor++]??null;if($token===null)throw new InvalidArgumentException('فرمول خالی یا ناقص است.');
    if($token==='+'||$token==='-')$left=['unary',$token,$this->parse(4)];
    elseif($token==='('){$left=$this->parse();$this->expect(')');}
    elseif($token[0]==='{')$left=['ref',substr($token,1,-1)];
    elseif(is_numeric($token))$left=['number',(float)$token];
    else{$name=strtoupper($token);if(!in_array($name,['SUM','AVG','MIN','MAX','ABS','ROUND','IF'],true))throw new InvalidArgumentException('تابع ناشناخته: '.$name);$this->expect('(');$args=[];if(($this->tokens[$this->cursor]??null)!==')'){do{$args[]=$this->parse();if(($this->tokens[$this->cursor]??null)!==',')break;$this->cursor++;}while(true);}$this->expect(')');if(!$args||($name==='IF'&&count($args)!==3)||($name==='ABS'&&count($args)!==1)||($name==='ROUND'&&count($args)>2))throw new InvalidArgumentException('تعداد ورودی تابع معتبر نیست.');$left=['call',$name,$args];}
    $precedence=['=='=>1,'!='=>1,'>'=>1,'<'=>1,'>='=>1,'<='=>1,'+'=>2,'-'=>2,'*'=>3,'/'=>3,'^'=>4];
    while(isset($precedence[$op=$this->tokens[$this->cursor]??''])&&$precedence[$op]>=$minimum){$this->cursor++;$left=['binary',$op,$left,$this->parse($precedence[$op]+($op==='^'?0:1))];}
    $this->depth--;return $left;
 }
 private function value(array $n,array $values): float {
    if($n[0]==='number')return $n[1];
    if($n[0]==='ref'){if(!isset($values[$n[1]])||!is_numeric($values[$n[1]]))throw new InvalidArgumentException('داده موجود نیست: '.$n[1]);return (float)$values[$n[1]];}
    if($n[0]==='unary')return ($n[1]==='-'?-1:1)*$this->value($n[2],$values);
    if($n[0]==='call'){if($n[1]==='IF')return $this->value($n[2][0],$values)!=0?$this->value($n[2][1],$values):$this->value($n[2][2],$values);$a=array_map(fn($v)=>$this->value($v,$values),$n[2]);return match($n[1]){'SUM'=>array_sum($a),'AVG'=>array_sum($a)/count($a),'MIN'=>min($a),'MAX'=>max($a),'ABS'=>abs($a[0]),'ROUND'=>round($a[0],max(0,min(6,(int)($a[1]??0))))};}
    $left=$this->value($n[2],$values);$right=$this->value($n[3],$values);$op=$n[1];if($op==='/'&&abs($right)<1e-12)throw new InvalidArgumentException('تقسیم بر صفر مجاز نیست.');if($op==='^'&&abs($right)>1000)throw new InvalidArgumentException('توان بیش از حد مجاز است.');
    $v=match($op){'+'=>$left+$right,'-'=>$left-$right,'*'=>$left*$right,'/'=>$left/$right,'^'=>$left**$right,'=='=> (float)($left==$right),'!='=>(float)($left!=$right),'>'=> (float)($left>$right),'<'=> (float)($left<$right),'>='=>(float)($left>=$right),'<='=>(float)($left<=$right)};
    if(!is_finite($v))throw new InvalidArgumentException('نتیجه عددی معتبر نیست.');return $v;
 }
 private function expect(string $expected): void {if(($this->tokens[$this->cursor++]??null)!==$expected)throw new InvalidArgumentException('انتظار «'.$expected.'» در فرمول.');}
}
