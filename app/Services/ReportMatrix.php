<?php
namespace App\Services;
use InvalidArgumentException;
class ReportMatrix
{
    public function build(array $b,array $rows): array
    {
        $rk=$b['matrix_row']??'';$ck=$b['matrix_column']??'';$vk=$b['matrix_value']??'';$groups=[];$columns=[];$buckets=[];$all=[];
        foreach($rows as $r){if(!array_key_exists($rk,$r)||!array_key_exists($ck,$r))throw new InvalidArgumentException('کلید ردیف یا ستون ماتریس موجود نیست.');$row=(string)($r[$rk]??'—');$col=(string)($r[$ck]??'—');$groups[$row]=true;$columns[$col]=true;$value=$r[$vk]??null;if(($b['aggregate']??'sum')==='count')$value=1;if(is_numeric($value)){$buckets[$row][$col][]=(float)$value;$all[$row][]=(float)$value;}}
        if(count($columns)>30||count($groups)>200)throw new InvalidArgumentException('ماتریس حداکثر ۲۰۰ ردیف و ۳۰ ستون دارد.');$aggregate=function($nums)use($b){if(!$nums)return null;return match($b['aggregate']??'sum'){'avg'=>array_sum($nums)/count($nums),'min'=>min($nums),'max'=>max($nums),'count'=>count($nums),default=>array_sum($nums)};};
        $keys=array_keys($columns);$out=[];$cols=[['key'=>'row_label','title'=>$b['matrix_row_title']??$rk]];foreach($keys as $i=>$key)$cols[]=['key'=>'col_'.$i,'title'=>(string)$key];if($b['totals']??true)$cols[]=['key'=>'total','title'=>'کل ردیف'];
        foreach(array_keys($groups) as $row){$r=['row_label'=>(string)$row];foreach($keys as $i=>$col)$r['col_'.$i]=$aggregate($buckets[$row][$col]??[]);if($b['totals']??true)$r['total']=$aggregate($all[$row]??[]);$out[]=$r;}
        if($b['totals']??true){$r=['row_label'=>'کل'];foreach($keys as $i=>$col){$nums=[];foreach($buckets as $group)$nums=array_merge($nums,$group[$col]??[]);$r['col_'.$i]=$aggregate($nums);}$r['total']=$aggregate(array_merge(...array_values($all?:[[]])));$out[]=$r;}
        return ['columns'=>$cols,'rows'=>$out];
    }
}
