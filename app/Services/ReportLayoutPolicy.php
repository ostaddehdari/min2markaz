<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Safe, centre-scoped report styles and persistent layout integrity. */
final class ReportLayoutPolicy
{
    public function validate(array $definition): void
    {
        $css=(string)($definition['page']['custom_css']??'');
        $this->checkCss($css,false,'CSS صفحه');
        $ids=[];
        foreach($definition['layout_rows']??[] as $row){
            $id=$row['id']??'';
            if(!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,40}$/',$id) || isset($ids[$id]))
                throw ValidationException::withMessages(['definition'=>'شناسه ردیف چیدمان تکراری یا نامعتبر است.']);
            $ids[$id]=count($row['columns']??[]);
            $cols=$row['columns']??[];
            if(!$cols || count($cols)>4 || array_sum($cols)<1 || array_sum($cols)>48)
                throw ValidationException::withMessages(['definition'=>'تقسیم عرض ردیف معتبر نیست.']);
            $this->checkCss((string)($row['custom_css']??''),true,'CSS ردیف');
        }
        foreach($definition['blocks']??[] as $block){
            $this->checkCss((string)($block['custom_css']??''),true,'CSS بلوک');
            $rowId=$block['layout_row_id']??null;
            if($rowId!==null && $rowId!=='' && (!isset($ids[$rowId]) || ($block['layout_col']??0)<0 || ($block['layout_col']??0)>=$ids[$rowId]))
                throw ValidationException::withMessages(['definition'=>'ستون انتخاب‌شده برای بلوک «'.($block['title']??''). '» در ردیف موجود نیست.']);
        }
    }
    private function checkCss(string $css,bool $declarations,string $label): void
    {
        if(preg_match('~[<>]|@import|url\s*\(|expression\s*\(|javascript\s*:|behavior\s*:~iu',$css))
            throw ValidationException::withMessages(['definition'=>$label.' شامل دستور ناامن یا نشانی خارجی است.']);
        if($declarations && (str_contains($css,'{') || str_contains($css,'}')))
            throw ValidationException::withMessages(['definition'=>$label.' فقط باید خاصیت و مقدار باشد؛ آکولاد مجاز نیست.']);
    }
}
