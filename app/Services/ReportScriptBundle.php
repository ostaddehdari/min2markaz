<?php
namespace App\Services;

class ReportScriptBundle
{
    public function code(array $d): string
    {
        $chunks=[];foreach($d['scripts']??[] as $s)if($s['enabled']??true)$chunks[]='// module: '.$s['key']."\n".$s['code'];$chunks[]="// main\n".($d['script']??'');
        $published=[];foreach($d['published_variables']??[] as $variable){$key=$variable['key']??'';if(($variable['auto_emit']??false)&&preg_match('/^[A-Za-z][A-Za-z0-9_]{0,40}$/',$key))$published[$key]=true;}
        if($published){$chunks[]="// automatically exposed design variables\n".implode("\n",array_map(fn($key)=>'emit('.json_encode($key).', '.$key.');',array_keys($published)));}
        return implode("\n",$chunks);
    }
    public function describe(array $d,string $message): string
    {
        if(!preg_match('/خط (\d+)/u',$message,$m))return $message;$line=(int)$m[1];$offset=0;foreach($d['scripts']??[] as $s)if($s['enabled']??true){$length=substr_count($s['code'],"\n")+2;if($line<=$offset+$length)return '['.$s['key'].'] '.preg_replace('/خط \d+/u','خط '.max(1,$line-$offset-1),$message,1);$offset+=$length;}return '[main] '.preg_replace('/خط \d+/u','خط '.max(1,$line-$offset-1),$message,1);
    }
}
