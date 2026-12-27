<?php
namespace App\Services\Mind2;

use Illuminate\Validation\ValidationException;

final class DocumentSchema
{
    private array $registry;
    private array $ids=[];
    private array $media=[];
    public function __construct() {
        $this->registry=json_decode(file_get_contents(resource_path('mind2-builder/core/registry.json')),true,512,JSON_THROW_ON_ERROR);
    }
    private function check(bool $ok,string $message): void { if (!$ok) throw ValidationException::withMessages(['document'=>$message]); }
    private function map(mixed $value,array $allowed): void {
        $this->check(is_array($value)&&($value===[]||!array_is_list($value)),'Expected object');
        foreach(array_keys($value) as $key) $this->check(in_array($key,$allowed,true),'Unknown field '.$key);
    }
    private function slug(mixed $s): bool { return is_string($s)&&strlen($s)<=80&&preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$s)===1; }
    private function value(mixed $v,array $def): bool {
        return match($def['type']){
            'repeater'=>$this->repeater($v,$def),
            'text'=>is_string($v)&&mb_strlen($v)<=10000,
            'url'=>is_string($v)&&($v===''||strlen($v)<=1000&&!str_contains($v,chr(92))&&!preg_match('/[\x00-\x20\x7f]/',$v)
                && (preg_match('~^(?:#[A-Za-z0-9_-]+|/(?!/)[A-Za-z0-9/_-]*(?:#[A-Za-z0-9_-]+)?)$~D',$v)===1||preg_match('~^https?://[A-Za-z0-9][^\s]*$~iD',$v)===1)),
            'media'=>is_string($v)&&($v===''||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$v)===1),
            'color'=>is_string($v)&&($v===''||preg_match('/^#[0-9A-Fa-f]{6}$/D',$v)===1),
            'integer'=>is_int($v)&&$v >= $def['min']&&$v <= $def['max'],
            'boolean'=>is_bool($v),
            'enum'=>in_array($v,$def['values'],true),
            default=>false,
        };
    }
    private function repeater(mixed $value,array $def): bool {
        if(!is_array($value)||!array_is_list($value)||count($value)>$def['max'])return false;
        $ids=[];
        foreach($value as $item){
            if(!is_array($item)||!is_string($item['id']??null)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$item['id'])||isset($ids[$item['id']]))return false;
            $ids[$item['id']]=true;
            foreach($item as $k=>$v)if($k!=='id'&&(!isset($def['fields'][$k])||!$this->value($v,$def['fields'][$k])))return false;
        }
        return true;
    }
    private function collectMedia(array $values,array $defs): void {
        foreach($values as $key=>$value){
            $def=$defs[$key]??[];
            if($value&&($def['type']??null)==='media')$this->media[$value]=true;
            if(($def['type']??null)==='repeater'&&is_array($value))foreach($value as $item)$this->collectMedia($item,$def['fields']);
        }
    }
    private function fields(mixed $value,array $defs): void {
        $this->map($value,array_keys($defs));
        foreach($value as $key=>$v) $this->check($this->value($v,$defs[$key]),'Invalid field '.$key);
    }
    public function validate(array $doc,?string $expectedKind=null): array {
        $this->ids=[];$this->media=[];
        $this->check(strlen(json_encode($doc,JSON_THROW_ON_ERROR))<=500000,'Document too large');
        $this->map($doc,['product','schemaVersion','kind','settings','conditions','nodes']);
        $kind=$doc['kind']??null;
        $this->check(($doc['product']??null)==='mind2-document'&&($doc['schemaVersion']??null)===$this->registry['version']
            &&in_array($kind,['page','header','footer'],true)&&(!$expectedKind||$kind===$expectedKind),'Unsupported schema or kind');
        $this->fields($doc['settings']??null,$this->registry['settings']);
        $conditions=$doc['conditions']??null;
        $this->check(is_array($conditions)&&array_is_list($conditions)&&count($conditions)<=32,'Invalid conditions');
        foreach($conditions as $c){
            $this->map($c,['scope','value','exclude']);
            $this->check(is_bool($c['exclude']??null)&&((($c['scope']??null)==='entire_site'&&($c['value']??null)==='')||(($c['scope']??null)==='page'&&$this->slug($c['value']??null))),'Invalid condition');
        }
        $this->nodes($doc['nodes']??null,$kind,null,0);
        return array_keys($this->media);
    }
    private function nodes(mixed $nodes,string $kind,?string $parent,int $depth): void {
        $this->check(is_array($nodes)&&array_is_list($nodes)&&$depth<=12,'Invalid document tree');
        foreach($nodes as $n){
            $this->map($n,['id','type','props','style','responsive','visibility','children']);
            $id=$n['id']??null;$type=$n['type']??null;
            $this->check(is_string($id)&&preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$id)===1&&!isset($this->ids[$id])&&count($this->ids)<500,'Duplicate or invalid node');
            $this->ids[$id]=true;
            $this->check(is_string($type)&&isset($this->registry['widgets'][$type]),'Unknown widget');
            $widget=$this->registry['widgets'][$type];
            $this->fields($n['props']??null,$widget['fields']);$this->fields($n['style']??null,$this->registry['styles']);
            $this->map($n['responsive']??null,['tablet','mobile']);
            foreach($n['responsive'] as $styles) $this->fields($styles,$this->registry['styles']);
            $this->map($n['visibility']??null,['desktop','tablet','mobile']);
            foreach($n['visibility'] as $visible) $this->check(is_bool($visible),'Invalid visibility');
            $children=$n['children']??null;
            $this->check(is_array($children)&&(($widget['container']??false)||count($children)===0),'Leaf cannot contain children');
            $this->check($parent==='row'?$type==='column':$type!=='column','Column must be inside row');
            if($kind!=='page'&&$parent===null) $this->check($type==='row','Layout root must be row');
            $this->collectMedia($n['props'],$widget['fields']);
            foreach([$n['style'],...array_values($n['responsive'])] as $styles) foreach($styles as $key=>$value) if($value && ($this->registry['styles'][$key]['type']??null)==='media') $this->media[$value]=true;
            $this->nodes($children,$kind,$type,$depth+1);
        }
    }
}
