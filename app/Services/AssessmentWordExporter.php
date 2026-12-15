<?php
namespace App\Services;
use Illuminate\Support\Str;
use ZipArchive;
class AssessmentWordExporter
{
 private function x($v): string {return htmlspecialchars(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u','',(string)($v??'')),ENT_XML1|ENT_QUOTES,'UTF-8');}
 private function paragraph(string $text, bool $heading=false): string {
    $runs='';foreach(preg_split('/\R/u',$text) as $i=>$line){if($i)$runs.='<w:r><w:br/></w:r>';$runs.='<w:r><w:rPr><w:rtl/><w:rFonts w:ascii="Tahoma" w:hAnsi="Tahoma" w:cs="Tahoma"/>'.($heading?'<w:b/>':'').'</w:rPr><w:t xml:space="preserve">'.$this->x($line).'</w:t></w:r>';}
    return '<w:p><w:pPr><w:bidi/><w:jc w:val="right"/>'.($heading?'<w:spacing w:before="220" w:after="140"/>':'<w:spacing w:after="100"/>').'</w:pPr>'.$runs.'</w:p>';
 }
 private function table(array $headers, array $rows, string $accent,array $cellColors=[]): string {
    $out='<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>';
    foreach(['top','left','bottom','right','insideH','insideV'] as $side)$out.='<w:'.$side.' w:val="single" w:sz="4" w:color="DCE5D8"/>';
    $out.='</w:tblBorders></w:tblPr>';
    foreach(array_merge([$headers],$rows) as $i=>$row){$out.='<w:tr>'.($i===0?'<w:trPr><w:tblHeader/></w:trPr>':'');foreach($row as $cellIndex=>$cell){$out.='<w:tc><w:tcPr><w:tcW w:w="'.(int)(5000/max(1,count($headers))).'" w:type="pct"/>'.($i===0?'<w:shd w:fill="'.$accent.'"/>':'').(($i>0&&preg_match('/^[a-fA-F0-9]{6}$/',$cellColors[$i-1][$cellIndex]??''))?'<w:shd w:fill="'.$cellColors[$i-1][$cellIndex].'"/>':'').'</w:tcPr>';$p=$this->paragraph(is_scalar($cell)?(string)$cell:'—',$i===0);if($i===0)$p=str_replace('<w:rtl/>','<w:rtl/><w:color w:val="FFFFFF"/>',$p);$out.=$p.'</w:tc>';}$out.='</w:tr>';}
    return $out.'</w:tbl>';
 }
 private function grid(string $first,string $second=''): string {
    $cell=fn($content)=>'<w:tc><w:tcPr><w:tcW w:w="2500" w:type="pct"/></w:tcPr>'.$content.'<w:p/></w:tc>';
    return '<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="5000" w:type="pct"/></w:tblPr><w:tr>'.$cell($first).$cell($second).'</w:tr></w:tbl>';
 }
 private function display(mixed $value): string {return is_bool($value)?($value?'بله':'خیر'):(is_array($value)?json_encode($value,JSON_UNESCAPED_UNICODE):(string)($value??'—'));}
 private function chartSvg(array $b): string {
    if(!empty($b['chart_svg'])){$svg=base64_decode(substr($b['chart_svg'],strlen('data:image/svg+xml;base64,')),true);if($svg!==false)return $svg;}
    if(in_array($b['chart_type']??'', ['donut','heatmap','horizontal','area','scatter'],true))return app(ReportChartSvg::class)->create($b);
    $rows=$b['chart_data']['rows']??[];$cols=$b['chart_data']['columns']??[];$values=[];foreach($rows as $r)foreach($cols as $c)if(is_numeric($r['cells'][$c['key']]??null))$values[]=$r['cells'][$c['key']];
    $max=max(array_merge([1],$values));$min=min(array_merge([0],$values));$palette=['#327c69','#d8a65b','#6b82ad','#aa7e9b'];$svg='<svg xmlns="http://www.w3.org/2000/svg" width="800" height="340" viewBox="0 0 800 340"><rect width="800" height="340" fill="white"/>';
    $y=fn($v)=>25+($max-$v)/($max-$min)*220;$group=700/max(1,count($rows));$bar=min(35,$group/max(2,count($cols)+1));
    if(($b['chart_type']??'bar')==='radar'&&count($rows)>=3){
        $cx=400;$cy=140;$radius=105;$count=count($rows);
        for($ring=1;$ring<=4;$ring++){$points=[];foreach($rows as $i=>$r){$angle=$i*2*M_PI/$count-M_PI/2;$points[]=(($cx+cos($angle)*$radius*$ring/4)).','.($cy+sin($angle)*$radius*$ring/4);}$svg.='<polygon points="'.implode(' ',$points).'" fill="none" stroke="#e2e8de"/>';}
        foreach($rows as $i=>$r){$angle=$i*2*M_PI/$count-M_PI/2;$svg.='<text x="'.($cx+cos($angle)*($radius+30)).'" y="'.($cy+sin($angle)*($radius+30)).'" text-anchor="middle" font-size="12" font-family="Tahoma">'.$this->x($r['label']).'</text>';}
        foreach($cols as $j=>$c){$points=[];foreach($rows as $i=>$r){$v=$r['cells'][$c['key']]??null;if(!is_numeric($v)){$points=[];break;}$scale=max(0,min(1,($v-$min)/($max-$min)));$angle=$i*2*M_PI/$count-M_PI/2;$points[]=($cx+cos($angle)*$radius*$scale).','.($cy+sin($angle)*$radius*$scale);}if($points)$svg.='<polygon points="'.implode(' ',$points).'" fill="'.$palette[$j%4].'" fill-opacity=".08" stroke="'.$palette[$j%4].'" stroke-width="2"/>';}
    }else{
        foreach($rows as $i=>$r){$cx=55+$group*($i+.5);$svg.='<text x="'.$cx.'" y="275" text-anchor="middle" font-size="12" font-family="Tahoma">'.$this->x($r['label']).'</text>';foreach($cols as $j=>$c){$value=$r['cells'][$c['key']]??null;if(!is_numeric($value))continue;$x=$cx+($j-(count($cols)-1)/2)*$bar;$top=min($y($value),$y(0));
            if(($b['chart_type']??'bar')==='line'){$prev=$rows[$i-1]['cells'][$c['key']]??null;if(is_numeric($prev))$svg.='<line x1="'.($x-$group).'" y1="'.$y($prev).'" x2="'.$x.'" y2="'.$y($value).'" stroke="'.$palette[$j%4].'" stroke-width="2"/>';$svg.='<circle cx="'.$x.'" cy="'.$y($value).'" r="4" fill="'.$palette[$j%4].'"/>';}
            else $svg.='<rect x="'.($x-$bar*.4).'" y="'.$top.'" width="'.($bar*.8).'" height="'.max(1,abs($y(0)-$y($value))).'" fill="'.$palette[$j%4].'"/>';
        }}
    }
    foreach($cols as $j=>$c)$svg.='<rect x="'.(40+$j*170).'" y="310" width="10" height="10" fill="'.$palette[$j%4].'"/><text x="'.(58+$j*170).'" y="320" font-family="Tahoma" font-size="12">'.$this->x($c['title']).'</text>';
    return $svg.'</svg>';
 }
 public function create(array $s): string {
    if(!class_exists(ZipArchive::class))throw new \RuntimeException('افزونه Zip برای خروجی Word باید فعال باشد.');
    $dir=storage_path('app/private/report-exports');if(!is_dir($dir))mkdir($dir,0750,true);$path=$dir.'/'.Str::uuid().'.docx';$zip=new ZipArchive();if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('ساخت خروجی Word ناموفق بود.');
    $a5=($s['page']['size']??'A4')==='A5';$a3=($s['page']['size']??'')==='A3';$w=$a3?16838:($a5?8391:11906);$h=$a3?23811:($a5?11906:16838);if(($s['page']['orientation']??'portrait')==='landscape')[$w,$h]=[$h,$w];$margin=(int)(($s['page']['margin']??12)*56.6929);$imageCx=(int)(($w-$margin*2)*635);$imageCy=(int)($imageCx*340/800);
    $accent=ltrim($s['page']['accent']??'#187766','#');$body=$this->paragraph($s['title'],true);$rels='';$image=0;$labels=['first_name'=>'نام','last_name'=>'نام خانوادگی','client_code'=>'شماره پرونده','gender'=>'جنسیت']+($s['profile_labels']??[]);
    $pending=null;foreach($s['blocks'] as $b){if($b['type']==='page_break'){if($pending!==null){$body.=$this->grid($pending);$pending=null;}$body.='<w:p><w:r><w:br w:type="page"/></w:r></w:p>';continue;}$before=$body;$body='';if(!empty($b['title']))$body.=$this->paragraph($b['title'],true);
        if(in_array($b['type'],['text','callout'],true))$body.=$this->paragraph($b['text']??'');
        if(in_array($b['type'],['profile','person_card'],true)){$profilePeople=$b['type']==='person_card'?(isset($s['people'][$b['person_index']??0])?[$s['people'][$b['person_index']??0]]:[]):$s['people'];$headers=['مشخصات'];foreach($profilePeople as $p)$headers[]=$p['label'];$rows=[];foreach($b['fields'] as $f){$row=[$labels[$f]??$f];foreach($profilePeople as $p)$row[]=$p['profile'][$f]??'—';$rows[]=$row;}$body.=$this->table($headers,$rows,$accent);}
        if($b['type']==='table'){$cellColors=[];foreach($b['computed_rows'] as $ri=>$r)foreach($b['columns'] as $ci=>$c)if(isset($r['colors'][$c['key']]))$cellColors[$ri][$ci+1]=ltrim($r['colors'][$c['key']],'#');$headers=array_merge(['شاخص'],array_column($b['columns'],'title'));$rows=[];foreach($b['computed_rows'] as $r){$row=[$r['label']];foreach($b['columns'] as $c)$row[]=$r['cells'][$c['key']]??'داده موجود نیست';$rows[]=$row;}$body.=$this->table($headers,$rows,$accent,$cellColors);}
        if(in_array($b['type'],['metric','card','progress'],true)){$body.=$this->paragraph($this->display($b['value']??'داده موجود نیست').' '.($b['unit']??''));if(!empty($b['subtitle']))$body.=$this->paragraph($b['subtitle']);if($b['type']==='progress')$body.=$this->paragraph('هدف: '.$this->display($b['target_value']??null).' — '.(($b['percent']??null)===null?'داده موجود نیست':round($b['percent'],2).'٪'));if(($b['card_style']??'')==='delta'&&is_numeric($b['comparison']??null)&&is_numeric($b['value']??null))$body.=$this->paragraph('تغییر نسبت به مرجع: '.($b['value']-$b['comparison']));}
        if($b['type']==='personality_compact'){
            foreach(array_chunk($b['data_rows']??[],12) as $chunk){
                $header=array_merge(['شاخص'],array_map(fn($r)=>(string)($r['code']??'—'),$chunk));
                $rows=[];
                foreach(['test'=>'تست','type'=>'تیپ','difference'=>'اختلاف'] as $key=>$label)
                    $rows[]=array_merge([$label],array_map(fn($r)=>$this->display($r[$key]??null),$chunk));
                $body.=$this->table($header,$rows,$accent);
            }
        }
        if(in_array($b['type'],['dataset','matrix','details'],true)){$headers=array_column($b['data_columns'],'title');$rows=[];foreach($b['data_rows'] as $r){$row=[];foreach($b['data_columns'] as $c)$row[]=is_numeric($r[$c['key']]??null)?(string)round((float)$r[$c['key']],$b['precision']??2):$this->display($r[$c['key']]??null);$rows[]=$row;}$body.=$this->table($headers,$rows,$accent);}
        if($b['type']==='readiness'){$r=$s['readiness']??['checks'=>[],'passed'=>0,'total'=>0];$body.=$this->paragraph($r['passed'].' از '.$r['total'].' پیش‌نیاز');$status=['ready'=>'آماده','missing'=>'ثبت نشده','in_progress'=>'در حال انجام','unscored'=>'در انتظار نمره','not_selected'=>'انتخاب نشده'];$rows=[];foreach($r['checks'] as $c)$rows[]=[$c['person_label'],$c['kind']==='profile'?($labels['profile.'.$c['key']]??$c['label']):$c['label'],$status[$c['status']]??$c['status']];$body.=$this->table(['شخص','پیش‌نیاز','وضعیت'],$rows,$accent);}
        if($b['type']==='chart'){$ratio=!empty($b['chart_svg'])?300/640:340/800;$chartCx=($b['span']??2)===1?(int)($imageCx/2):$imageCx;$imageCy=(int)(min($chartCx*$ratio,($b['height']??220)*9525));$image++;$zip->addFromString('word/media/chart'.$image.'.svg',$this->chartSvg($b));$rels.='<Relationship Id="chart'.$image.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/chart'.$image.'.svg"/>';$body.='<w:p><w:r><w:drawing><wp:inline><wp:extent cx="'.$chartCx.'" cy="'.$imageCy.'"/><wp:docPr id="'.$image.'" name="Chart '.$image.'"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="Chart"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="chart'.$image.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$chartCx.'" cy="'.$imageCy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';}
        $chunk=$body;$body=$before;
        if(($b['span']??2)===1){if($pending===null)$pending=$chunk;else{$body.=$this->grid($pending,$chunk);$pending=null;}}
        else{if($pending!==null){$body.=$this->grid($pending);$pending=null;}$body.=$chunk;}
    }
    if($pending!==null)$body.=$this->grid($pending);
    if(!empty($s['warnings']))$body.=$this->paragraph('موارد نیازمند بررسی: '.implode('؛ ',$s['warnings']));
    $a5=($s['page']['size']??'A4')==='A5';$a3=($s['page']['size']??'')==='A3';$w=$a3?16838:($a5?8391:11906);$h=$a3?23811:($a5?11906:16838);if(($s['page']['orientation']??'portrait')==='landscape')[$w,$h]=[$h,$w];$margin=(int)(($s['page']['margin']??12)*56.6929);$font=(int)($s['page']['font_size']??12)*2;
    $section='<w:sectPr><w:headerReference w:type="default" r:id="header"/><w:footerReference w:type="default" r:id="footer"/><w:pgSz w:w="'.$w.'" w:h="'.$h.'"/><w:pgMar w:top="'.$margin.'" w:right="'.$margin.'" w:bottom="'.$margin.'" w:left="'.$margin.'" w:header="300" w:footer="300"/><w:bidi/></w:sectPr>';
    $ns='xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
    $zip->addFromString('word/document.xml','<?xml version="1.0" encoding="UTF-8"?><w:document '.$ns.'><w:body>'.$body.$section.'</w:body></w:document>');
    $zip->addFromString('word/header.xml','<?xml version="1.0" encoding="UTF-8"?><w:hdr '.$ns.'>'.$this->paragraph($s['page']['header']??'').'</w:hdr>');
    $zip->addFromString('word/footer.xml','<?xml version="1.0" encoding="UTF-8"?><w:ftr '.$ns.'>'.$this->paragraph($s['page']['footer']??'').'<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:ftr>');
    $zip->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
    $zip->addFromString('word/_rels/document.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'<Relationship Id="styles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="header" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header.xml"/><Relationship Id="footer" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer.xml"/></Relationships>');
    $zip->addFromString('word/styles.xml','<?xml version="1.0"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Tahoma" w:hAnsi="Tahoma" w:cs="Tahoma"/><w:sz w:val="'.$font.'"/><w:szCs w:val="'.$font.'"/><w:rtl/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:bidi/></w:pPr></w:pPrDefault></w:docDefaults></w:styles>');
    $zip->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="svg" ContentType="image/svg+xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/header.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>');
    $zip->close();chmod($path,0640);return $path;
 }
}
