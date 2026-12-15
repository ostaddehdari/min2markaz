<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * 0.44.14 — Layout-only redesign of the two known Man/Mardom templates.
 * No change to answers, clients, assessments, reference tables, or calculation scripts.
 * Existing report documents remain immutable. Prior template revisions are retained.
 */
return new class extends Migration {
    private function columns(array $labels): array
    {
        $out=[];
        foreach($labels as $key=>$title) $out[]=['key'=>$key,'title'=>$title];
        return $out;
    }

    private function text(string $id, string $title, string $body, string $row, int $col, string $css=''): array
    {
        return [
            'id'=>$id,'type'=>'text','title'=>$title,'text'=>$body,'span'=>2,
            'layout_row_id'=>$row,'layout_col'=>$col,'custom_css'=>$css,
        ];
    }

    private function card(string $id,string $title,string $path,string $row,int $col,string $tone='blue'): array
    {
        return [
            'id'=>$id,'type'=>'card','title'=>$title,'value_path'=>$path,
            'card_style'=>'compact','tone'=>$tone,'span'=>2,
            'layout_row_id'=>$row,'layout_col'=>$col,
            'custom_css'=>'margin:0; border-radius:7px;',
        ];
    }

    private function data(string $id,string $title,string $dataset,array $columns,string $row,int $col=0,string $style='striped'): array
    {
        return [
            'id'=>$id,'type'=>'dataset','title'=>$title,'dataset'=>$dataset,
            'data_columns'=>$this->columns($columns),'table_style'=>$style,
            'span'=>2,'layout_row_id'=>$row,'layout_col'=>$col,
            'custom_css'=>'margin:0; min-width:0;',
        ];
    }

    private function row(string $id,array $columns,string $css=''): array
    {
        return ['id'=>$id,'columns'=>$columns,'custom_css'=>$css];
    }

    private function sharedTop(string $prefix): array
    {
        $reportKind=str_starts_with($prefix,'mmS') ? 'گزارش مختصر شخصیت‌شناسی' : 'گزارش تفصیلی شخصیت‌شناسی';
        return [
            $this->text('mm_file','کد پرونده','{{ vars.client_code }}',$prefix.'_header',0,'text-align:right; border:0;'),
            $this->text('mm_identity_title','باسمه تعالی',$reportKind.' — من و مردم',$prefix.'_header',1,'text-align:center; border:0;'),
            $this->text('mm_national','کد ملی','{{ vars.national_code }}',$prefix.'_header',2,'text-align:left; direction:rtl; border:0;'),
            $this->text('mm_person','مراجعه‌کننده','{{ vars.client_name }}',$prefix.'_person',0),
            $this->text('mm_type','تیپ اصلی / فرعی','{{ vars.type_pair }} · {{ vars.main_type_name }} / {{ vars.secondary_type_name }}',$prefix.'_person',1),
            $this->text('mm_ratio','درصد ترکیب تیپ','{{ vars.main_percent }}٪ / {{ vars.secondary_percent }}٪',$prefix.'_person',2),
            $this->card('mm_self','نمره من','vars.self_score',$prefix.'_scores',0,'blue'),
            $this->card('mm_people','نمره مردم','vars.people_score',$prefix.'_scores',1,'green'),
        ];
    }

    private function shortDesign(): array
    {
        $rows=[
            $this->row('mmS_header',[3,6,3],'padding:0 0 10px; border-bottom:1px solid #cfd7e2;'),
            $this->row('mmS_person',[5,4,3],'margin-top:8px;'),
            $this->row('mmS_scores',[6,6]),
            $this->row('mmS_comparison',[12],'margin-top:9px;'),
            $this->row('mmS_caption',[12]),
            $this->row('mmS_break',[12]),
            $this->row('mmS_catalog',[12]),
        ];
        $blocks=$this->sharedTop('mmS');
        $blocks[]=[
            'id'=>'mm_comparison','type'=>'personality_compact','title'=>'مقایسه آزمون با ارزش مزاجی · صفات دارای اختلاف ۲۵ و بیشتر',
            'dataset'=>'vars.short_grid','data_columns'=>$this->columns(['code'=>'کد','test'=>'تست','type'=>'تیپ','difference'=>'اختلاف']),
            'table_style'=>'minimal','span'=>2,'layout_row_id'=>'mmS_comparison','layout_col'=>0,
            'custom_css'=>'margin:0; padding:6px 0;',
        ];
        $blocks[]=$this->text('mm_short_note','راهنمای خواندن جدول',
            'تست: میانگین اعتبارسنجی پاسخ‌های «من» و «مردم» | تیپ: ارزش مورد انتظار با توجه به تیپ اصلی، فرعی و درصدها | اختلاف: تست منهای تیپ. فقط صفات با اختلاف مطلق حداقل ۲۵ نمایش داده می‌شوند.',
            'mmS_caption',0,'font-size:9px; color:#657386; border-top:1px solid #dce2e8; padding-top:8px;');
        $blocks[]=['id'=>'mm_page_break','type'=>'page_break','span'=>2,'layout_row_id'=>'mmS_break','layout_col'=>0];
        $blocks[]=$this->data('mm_catalog','راهنمای شماره و عنوان ۷۵ صفت','vars.trait_catalog',
            ['code'=>'کد صفت','title'=>'عنوان صفت','weight'=>'ضریب اهمیت'],'mmS_catalog',0,'minimal');
        return [$rows,$blocks];
    }

    private function detailedDesign(): array
    {
        $rows=[
            $this->row('mmD_header',[3,6,3],'padding:0 0 10px; border-bottom:1px solid #d6dfeb;'),
            $this->row('mmD_person',[5,4,3]),
            $this->row('mmD_scores',[6,6]),
            $this->row('mmD_intro',[12]),
            $this->row('mmD_all_traits',[12]),
            $this->row('mmD_break1',[12]),
            $this->row('mmD_growth',[12]),
            $this->row('mmD_decline',[12]),
            $this->row('mmD_innate',[6,6]),
            $this->row('mmD_break2',[12]),
            $this->row('mmD_composites',[12]),
            $this->row('mmD_catalog',[12]),
        ];
        $blocks=$this->sharedTop('mmD');
        $blocks[]=$this->text('mm_method','روش خواندن گزارش',
            'نمره تست از پاسخ‌های اعتبارسنجی‌شده دو آزمون محاسبه می‌شود؛ نمره تیپی از ترکیب ارزش دو مزاج به دست می‌آید. اختلاف مثبت یعنی بالاتر از انتظار تیپی و اختلاف منفی یعنی پایین‌تر از آن؛ این مقایسه به‌تنهایی تغییر زمانی یا علت روان‌شناختی را اثبات نمی‌کند.',
            'mmD_intro',0,'padding:9px 12px; border-right:3px solid #3c718a; background:#f1f6f9; border-radius:4px;');
        $blocks[]=$this->data('mm_traits','نمای کامل ۷۵ صفت','vars.traits',[
            'code'=>'کد','title'=>'عنوان صفت','self'=>'من','people'=>'مردم',
            'test'=>'نمره تست','type'=>'نمره تیپی','difference'=>'اختلاف','final'=>'نمره نهایی',
        ],'mmD_all_traits');
        $blocks[]=['id'=>'mm_break1','type'=>'page_break','span'=>2,'layout_row_id'=>'mmD_break1','layout_col'=>0];
        $blocks[]=$this->data('mm_growth','صفات بالاتر از انتظار تیپی','vars.growth',[
            'code'=>'کد','title'=>'عنوان صفت','test'=>'تست','type'=>'تیپ','difference'=>'اختلاف مثبت',
        ],'mmD_growth');
        $blocks[]=$this->data('mm_decline','صفات پایین‌تر از انتظار تیپی','vars.decline',[
            'code'=>'کد','title'=>'عنوان صفت','test'=>'تست','type'=>'تیپ','difference'=>'اختلاف منفی',
        ],'mmD_decline');
        $blocks[]=$this->data('mm_strong','قوت‌های فطری تیپ','vars.innate_strengths',[
            'code'=>'کد','title'=>'صفت','type'=>'ارزش تیپی',
        ],'mmD_innate',0,'minimal');
        $blocks[]=$this->data('mm_weak','ضعف‌های فطری تیپ','vars.innate_weaknesses',[
            'code'=>'کد','title'=>'صفت','type'=>'ارزش تیپی',
        ],'mmD_innate',1,'minimal');
        $blocks[]=['id'=>'mm_break2','type'=>'page_break','span'=>2,'layout_row_id'=>'mmD_break2','layout_col'=>0];
        $blocks[]=$this->data('mm_composites','شاخص‌های ترکیبی محاسباتی','vars.composites',[
            'title'=>'شاخص','value'=>'نمره','source_count'=>'تعداد مؤلفه','status'=>'وضعیت',
        ],'mmD_composites');
        $blocks[]=$this->data('mm_catalog','راهنمای کد صفت و ضریب اهمیت','vars.trait_catalog',[
            'code'=>'کد','title'=>'عنوان صفت','weight'=>'ضریب',
        ],'mmD_catalog',0,'minimal');
        return [$rows,$blocks];
    }

    private function styles(string $format): string
    {
        $common=<<<'CSS'
.report-paper{--report-accent:#253653;color:#243146;font-family:Vazirmatn,Tahoma,sans-serif;line-height:1.6;}
.report-paper h1{display:none;}
.report-paper .report-page-header{border-bottom:1px solid #dce3ec;font-size:9px;color:#758196;padding-bottom:5px;}
.report-paper .report-page-footer{border-top:1px solid #dce3ec;font-size:9px;color:#7b8799;padding-top:9px;}
.report-paper .report-layout-wrapper{margin:4px 0 11px;}
.report-paper .report-layout-row{gap:8px;}
.report-paper .report-layout-column{gap:5px;}
.report-paper .report-block{margin-bottom:0;min-width:0;}
.report-paper .report-block h2{font-size:10px;font-weight:700;margin:0 0 6px;color:#253653;line-height:1.6;}
.report-paper .report-block .report-text{font-size:10px;line-height:1.8;}
.report-paper [data-report-block="mm_identity_title"] h2{font-size:15px;text-align:center;margin:0;color:#172943;}
.report-paper [data-report-block="mm_identity_title"] .report-text{font-size:13px;font-weight:750;text-align:center;color:#263957;}
.report-paper [data-report-block="mm_file"],.report-paper [data-report-block="mm_national"]{font-size:9px;color:#63738a;padding-top:2px;}
.report-paper [data-report-block="mm_file"] h2,.report-paper [data-report-block="mm_national"] h2{font-size:9px;color:#71819a;margin:0;}
.report-paper [data-report-block="mm_person"],.report-paper [data-report-block="mm_type"],.report-paper [data-report-block="mm_ratio"]{border:1px solid #e0e6ee;border-radius:6px;padding:8px 10px;background:#f9fbfd;}
.report-paper [data-report-block="mm_person"] .report-text,.report-paper [data-report-block="mm_type"] .report-text,.report-paper [data-report-block="mm_ratio"] .report-text{font-weight:700;font-size:10px;color:#233651;}
.report-paper .report-stat-card{min-height:0;padding:9px 12px;border-radius:6px;box-shadow:none;}
.report-paper .report-stat-card strong{font-size:19px;}
.report-paper .report-table th,.report-paper .report-table td{padding:5px 6px;line-height:1.7;}
.report-paper .report-table th{background:#253653;color:white;}
.report-paper .report-dataset.style-minimal th{background:#ecf0f5;color:#263a56;border-bottom:1px solid #c7d3e0;}
.report-paper .report-data-controls{display:none;}
.report-paper .report-warnings{font-size:9px;}
@media print{
.report-paper .report-layout-wrapper{break-inside:auto!important;}
.report-paper .report-layout-wrapper:has(.report-page-break){break-after:page!important;break-inside:avoid!important;}
.report-paper .report-page-break,.report-paper .report-block:has(.report-page-break){break-before:auto!important;page-break-before:auto!important;}
.report-paper .report-table thead{display:table-header-group;}
.report-paper .report-dataset tr{break-inside:avoid;}
.report-paper .report-layout-column{break-inside:auto!important;}
.report-paper [data-layout-row="mmD_all_traits"] .report-layout-row,.report-paper [data-layout-row="mmD_growth"] .report-layout-row,.report-paper [data-layout-row="mmD_decline"] .report-layout-row,.report-paper [data-layout-row="mmD_catalog"] .report-layout-row,.report-paper [data-layout-row="mmS_catalog"] .report-layout-row{display:block!important;}
.report-paper [data-report-block="mm_traits"],.report-paper [data-report-block="mm_growth"],.report-paper [data-report-block="mm_decline"],.report-paper [data-report-block="mm_catalog"]{break-inside:auto!important;}
}
CSS;
        if($format==='short'){
            return $common."\n".<<<'CSS'
.report-paper .report-compact-table{font-size:9px;table-layout:fixed;}
.report-paper .report-compact-table th{width:55px;text-align:right;background:#e9edf3;color:#243550;border:1px solid #c5ced9;font-weight:700;}
.report-paper .report-compact-table td{text-align:center;font-variant-numeric:tabular-nums;border:1px solid #c5ced9;background:white;}
.report-paper .report-compact-wrap{margin:3px 0 10px;overflow:visible;}
.report-paper [data-report-block="mm_comparison"] h2{border-bottom:1px solid #dce4ec;padding-bottom:6px;margin-bottom:9px;}
.report-paper [data-report-block="mm_short_note"] h2{font-size:9px;color:#637389;}
.report-paper [data-report-block="mm_short_note"] .report-text{font-size:9px;color:#66768b;}
.report-paper [data-report-block="mm_catalog"] .report-table{font-size:9px;}
CSS;
        }
        return $common."\n".<<<'CSS'
.report-paper [data-report-block="mm_method"] .report-text{font-size:10px;color:#3c536b;}
.report-paper [data-report-block="mm_traits"] .report-table{font-size:9px;table-layout:auto;}
.report-paper [data-report-block="mm_growth"] h2,.report-paper [data-report-block="mm_decline"] h2,.report-paper [data-report-block="mm_strong"] h2,.report-paper [data-report-block="mm_weak"] h2,.report-paper [data-report-block="mm_composites"] h2{background:#eaf0f6;border-right:3px solid #507a98;padding:7px 10px;border-radius:3px;}
.report-paper [data-report-block="mm_strong"] .report-table,.report-paper [data-report-block="mm_weak"] .report-table{font-size:9px;}
.report-paper [data-report-block="mm_catalog"] .report-table{font-size:9px;}
CSS;
    }

    public function up(): void
    {
        if(!Schema::hasTable('assessment_report_templates')) return;
        $targets=[
            'a78e55e4-fe29-47bc-b532-db4080ccc713'=>'short',
            '5f2de3f4-504b-483f-a91c-648822dd17ca'=>'detailed',
        ];
        foreach($targets as $publicId=>$format){
            DB::transaction(function()use($publicId,$format){
                $template=DB::table('assessment_report_templates')->where('public_id',$publicId)->lockForUpdate()->first();
                if(!$template)return;
                $definition=json_decode($template->definition,true);
                if(!is_array($definition))return;
                if(!in_array($definition['personality_engine']['studio']??'', ['0.44.8','0.44.6','0.44.5'],true))return;
                if(($definition['personality_engine']['design_revision']??'')==='0.44.14')return;
                if(Schema::hasTable('assessment_report_template_versions')) {
                    DB::table('assessment_report_template_versions')->insertOrIgnore([
                        'template_id'=>$template->id,'revision'=>$template->revision,
                        'definition'=>$template->definition,'created_by'=>$template->created_by,'created_at'=>now(),
                    ]);
                }
                [$rows,$blocks]=$format==='short'?$this->shortDesign():$this->detailedDesign();
                $legacyIds=['report_title','client_info','identity_table','self_score','people_score','type_summary','comparison_matrix','important_table','traits_guide','trait_guide','all_traits','up_traits','down_traits','innate_strong','innate_weak','composites'];
                $unknown=[];
                foreach(($definition['blocks']??[]) as $block){
                    if(!in_array($block['id']??'', $legacyIds,true)&&!str_starts_with((string)($block['id']??''),'mm_')){
                        $unknown[]=$block;
                    }
                }
                if($unknown){
                    $extraId=$format==='short'?'mmS_custom':'mmD_custom';
                    $rows[]=$this->row($extraId,[12]);
                    foreach($unknown as $block){
                        $block['layout_row_id']=$extraId;
                        $block['layout_col']=0;
                        $blocks[]=$block;
                    }
                }
                $definition['layout_rows']=$rows;
                $definition['blocks']=$blocks;
                $definition['page']=array_merge($definition['page']??[],[
                    'size'=>'A4','orientation'=>$format==='short'?'landscape':'portrait',
                    'margin'=>$format==='short'?10:12,'font_size'=>10,'density'=>'compact',
                    'accent'=>'#253653','header'=>'مرکز مشاوره انشا | گزارش شخصیت‌شناسی من و مردم',
                    'footer'=>'گزارش تحلیلی براساس پاسخ‌های آزمون من و مردم و ارزش‌های مزاجی — برای تفسیر تخصصی',
                    'custom_css'=>$this->styles($format),
                ]);
                $definition['personality_engine']['design_revision']='0.44.14';
                $definition['personality_engine']['design_mode']='multi_column_editorial';
                $new=json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
                DB::table('assessment_report_templates')->where('id',$template->id)->update([
                    'definition'=>$new,'revision'=>$template->revision+1,'updated_at'=>now(),
                ]);
                if(Schema::hasTable('assessment_report_template_versions')) {
                    DB::table('assessment_report_template_versions')->insertOrIgnore([
                        'template_id'=>$template->id,'revision'=>$template->revision+1,
                        'definition'=>$new,'created_by'=>$template->created_by,'created_at'=>now(),
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        // Never delete user edits or previously generated documents on rollback.
    }
};
