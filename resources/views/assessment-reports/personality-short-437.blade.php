@extends('layouts.app',['title'=>'گزارش مختصر من و مردم'])
@section('content')
@php($items=$result['important'])
@if(!empty($studioError))<div class="ensha-card p-4 mb-3" role="alert" style="border:1px solid #edc97f;background:#fffaf0"><strong>وضعیت محاسبه:</strong> {{ $studioError }}
@if(!empty($answerDiagnostics))<ul class="mt-2">@foreach($answerDiagnostics as $label=>$diag)<li>{{ $label }}: {{ $diag['defined_questions']??0 }} سؤال تعریف‌شده، {{ $diag['stored_responses']??0 }} پاسخ ثبت‌شده و {{ $diag['recognized_answers']??0 }} پاسخ عددی معتبر از ۷۵؛ شماره‌های ناقص: {{ implode('، ',array_slice($diag['missing_questions']??[],0,12)) }}</li>@endforeach</ul>@endif</div>@endif
<div class="ensha-card p-5" dir="rtl" style="background:white;color:#222">
<div class="flex justify-between items-center mb-4"><b>باسمه تعالی — گزارش مختصر تست من و مردم</b><span>کد پرونده: {{ $client->client_code }}</span></div>
<div class="flex flex-wrap gap-8 mb-4"><span>نام: {{ $client->user?->display_name }}</span><span>تیپ: {{ $result['type'] }} ({{ $result['main_percent'] }}٪ / {{ $result['secondary_percent'] }}٪)</span><span>من: {{ $result['global']['self']??'—' }}</span><span>مردم: {{ $result['global']['people']??'—' }}</span><span>عقل: —</span></div>
<p class="mb-2 text-sm">صفات با اختلاف ۲۵ واحد و بیشتر؛ در صورت ناقص بودن آزمون‌ها، نتیجه‌ای ساخته نمی‌شود.</p>
<div style="overflow-x:auto"><table style="border-collapse:collapse;text-align:center;min-width:100%"><tbody>
<tr><th style="border:1px solid #555;padding:6px">کد</th>@foreach($items as $t)<td style="border:1px solid #555;padding:6px">{{ $t['code']??$t['index'] }}</td>@endforeach</tr>
<tr><th style="border:1px solid #555;padding:6px">تست</th>@foreach($items as $t)<td style="border:1px solid #555;padding:6px">{{ $t['test_score'] }}</td>@endforeach</tr>
<tr><th style="border:1px solid #555;padding:6px">تیپ</th>@foreach($items as $t)<td style="border:1px solid #555;padding:6px">{{ $t['expected_score'] }}</td>@endforeach</tr>
<tr><th style="border:1px solid #555;padding:6px">اختلاف</th>@foreach($items as $t)<td style="border:1px solid #555;padding:6px">{{ abs($t['difference']) }}</td>@endforeach</tr>
</tbody></table></div>
@if(!$items)<p class="my-4">صفت دارای اختلاف ۲۵ یا بیشتر یافت نشد یا پاسخ‌های معتبر کافی نیست.</p>@endif
<p class="mt-4">پاسخ‌های شناسایی‌شده: من {{ $result['complete_self'] }} / ۷۵، مردم {{ $result['complete_people'] }} / ۷۵</p>
<div class="mt-4" style="columns:3;column-gap:12px">@foreach($result['traits'] as $t)<div style="break-inside:avoid;font-size:12px">{{ $t['code']??$t['index'] }} — {{ $t['title'] }}</div>@endforeach</div>
<a class="underline mt-5 inline-block" href="{{ route('personality437.detailed',$client) }}?type={{ $result['type'] }}&percent={{ $result['main_percent'] }}">گزارش مفصل ←</a>
</div>
@endsection
