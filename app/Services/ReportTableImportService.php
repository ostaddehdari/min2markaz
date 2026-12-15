<?php
namespace App\Services;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ReportTableImportService
{
    public function parse(UploadedFile $file): array
    {
        $ext=strtolower($file->getClientOriginalExtension());
        $raw=file_get_contents($file->getRealPath());
        if($raw===false||strlen($raw)>5_000_000)$this->error('فایل جدول باید کمتر از ۵ مگابایت باشد.');
        $rows=match($ext){'csv'=>$this->csv($raw),'json'=>$this->json($raw),'xlsx'=>$this->xlsx($file->getRealPath()),default=>$this->error('فقط CSV، JSON و XLSX پشتیبانی می‌شود.')};
        if(!$rows)$this->error('فایل هیچ ردیفی ندارد.');
        if(count($rows)>2000)$this->error('حداکثر ۲۰۰۰ ردیف قابل ورود است.');
        $headers=[];$seen=[];foreach(array_keys($rows[0]) as $i=>$value){$base=$this->key((string)$value);$key=$base;$n=2;while(isset($seen[$key]))$key=substr($base,0,37).'_'.$n++;$seen[$key]=true;$headers[]=$key;}
        if(!$headers||count($headers)>40)$this->error('جدول باید بین ۱ تا ۴۰ ستون داشته باشد.');
        $original=array_keys($rows[0]);$clean=[];
        foreach($rows as $row){$item=[];foreach($original as $i=>$name)$item[$headers[$i]]=$this->scalar($row[$name]??null);$clean[]=$item;}
        $columns=[];foreach($headers as $key){$values=array_values(array_filter(array_column($clean,$key),fn($v)=>$v!==null&&$v!==''));$type=$values&&count(array_filter($values,'is_numeric'))===count($values)?'number':(count($values)&&count(array_filter($values,'is_bool'))===count($values)?'boolean':'text');$columns[]=['key'=>$key,'title'=>(string)($original[array_search($key,$headers,true)]??$key),'type'=>$type,'required'=>false,'unique'=>false];if($type==='number')foreach($clean as &$r)if($r[$key]!==null&&$r[$key]!=='')$r[$key]=(float)$r[$key];unset($r);}
        return ['columns'=>$columns,'rows'=>$clean];
    }
    private function csv(string $raw): array
    {
        $raw=preg_replace('/^\xEF\xBB\xBF/','',$raw);$stream=fopen('php://temp','r+');fwrite($stream,$raw);rewind($stream);$head=fgetcsv($stream);if(!$head)return [];$rows=[];
        while(($values=fgetcsv($stream))!==false){if(count($values)===1&&trim((string)$values[0])==='')continue;$values=array_pad(array_slice($values,0,count($head)),count($head),null);$rows[]=array_combine($head,$values);}fclose($stream);return $rows;
    }
    private function json(string $raw): array
    {
        try{$data=json_decode($raw,true,30,JSON_THROW_ON_ERROR);}catch(\JsonException){$this->error('ساختار JSON معتبر نیست.');}
        if(isset($data['rows'])&&is_array($data['rows']))$data=$data['rows'];if(!is_array($data)||!array_is_list($data))$this->error('JSON باید آرایه‌ای از ردیف‌ها باشد.');foreach($data as $row)if(!is_array($row)||array_is_list($row))$this->error('هر ردیف JSON باید آبجکت باشد.');return $data;
    }
    private function xlsx(string $path): array
    {
        if(!class_exists(\ZipArchive::class))$this->error('افزونه ZipArchive سرور برای خواندن XLSX فعال نیست؛ فایل را CSV ذخیره کنید.');
        $zip=new \ZipArchive();if($zip->open($path)!==true)$this->error('فایل XLSX باز نشد.');
        $shared=[];$xml=$zip->getFromName('xl/sharedStrings.xml');if($xml!==false){$doc=simplexml_load_string($xml);foreach($doc->si??[] as $si)$shared[]=$this->xlsxText($si);}
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();if($sheet===false)$this->error('اولین برگه XLSX پیدا نشد.');$doc=simplexml_load_string($sheet);$matrix=[];
        foreach($doc->sheetData->row??[] as $row){$line=[];foreach($row->c as $cell){$ref=(string)$cell['r'];preg_match('/^[A-Z]+/',$ref,$m);$index=$this->columnIndex($m[0]??'A');$type=(string)$cell['t'];$value=$type==='inlineStr'?$this->xlsxText($cell->is):((string)($cell->v??''));if($type==='s')$value=$shared[(int)$value]??'';if($type==='b')$value=$value==='1';$line[$index]=$value;}if($line){$width=max(array_keys($line))+1;$matrix[]=array_replace(array_fill(0,$width,null),$line);}}
        if(!$matrix)return [];$header=array_map(fn($v)=>trim((string)$v),array_shift($matrix));$header=array_map(fn($v,$i)=>$v!==''?$v:'column_'.($i+1),$header,array_keys($header));$rows=[];foreach($matrix as $line){$line=array_pad($line,count($header),null);$rows[]=array_combine($header,array_slice($line,0,count($header)));}return $rows;
    }
    private function xlsxText($node): string {$text='';foreach($node->xpath('.//*[local-name()="t"]')?:[] as $t)$text.=(string)$t;return $text;}
    private function columnIndex(string $letters): int {$n=0;foreach(str_split($letters) as $c)$n=$n*26+(ord($c)-64);return max(0,$n-1);}
    private function key(string $value): string {$v=strtolower(trim($value));$v=preg_replace('/[^a-z0-9_]+/','_',$v);$v=trim($v,'_');if($v===''||ctype_digit($v[0]))$v='column_'.$v;return substr($v,0,41);}
    private function scalar(mixed $value): mixed {if($value===null||is_scalar($value))return $value;return json_encode($value,JSON_UNESCAPED_UNICODE);}
    private function error(string $message): never {throw ValidationException::withMessages(['file'=>$message]);}
}
