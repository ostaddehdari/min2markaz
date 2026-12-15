@extends('layouts.app',['title'=>'گزارش مفصل من و مردم'])
@section('content')
@if(!empty($studioError))<div class="ensha-card p-4 mb-3" role="alert" style="border:1px solid #edc97f;background:#fffaf0"><strong>وضعیت محاسبه:</strong> {{ $studioError }}
@if(!empty($answerDiagnostics))<ul class="mt-2">@foreach($answerDiagnostics as $label=>$diag)<li>{{ $label }}: {{ $diag['defined_questions']??0 }} سؤال تعریف‌شده، {{ $diag['stored_responses']??0 }} پاسخ ثبت‌شده و {{ $diag['recognized_answers']??0 }} پاسخ عددی معتبر از ۷۵؛ شماره‌های ناقص: {{ implode('، ',array_slice($diag['missing_questions']??[],0,12)) }}</li>@endforeach</ul>@endif</div>@endif
<div class="ensha-card p-5" dir="rtl" style="background:white;color:#222"><h1 class="text-xl font-bold">باسمه تعالی — گزارش تفصیلی من و مردم</h1>
<div class="my-4 flex flex-wrap gap-5"><span>نام: {{ $client->user?->display_name }}</span><span>کد: {{ $client->client_code }}</span><span>تیپ: {{ $result['type'] }}</span><span>درصد: {{ $result['main_percent'] }} / {{ $result['secondary_percent'] }}</span><span>من: {{ $result['global']['self']??'ناموجود' }}</span><span>مردم: {{ $result['global']['people']??'ناموجود' }}</span><span>عقل: فرمول نامشخص</span></div>
<p class="mb-3 text-sm">نمره «تیپ» از جدول ارزش‌ها و نمره «تست» از پاسخ‌های واقعی محاسبه می‌شود. نمره‌های ناقص با خط تیره نشان داده می‌شوند.</p>
<div style="overflow-x:auto"><table class="w-full" style="border-collapse:collapse"><thead><tr>@foreach(['کد','صفت','من (خام)','مردم (خام)','تست','تیپ','اختلاف','نهایی','وضعیت فطری'] as $h)<th style="border:1px solid #ccc;padding:7px">{{ $h }}</th>@endforeach</tr></thead><tbody>
@foreach($result['traits'] as $t)<tr>@foreach([$t['code']??$t['index'],$t['title'],$t['self_raw'],$t['people_raw'],$t['test_score'],$t['expected_score'],$t['difference'],$t['final_score'],['strong'=>'قوت','weak'=>'ضعف','neutral'=>'میانه','unknown'=>'نامشخص'][$t['innate']]] as $value)<td style="border:1px solid #ddd;padding:6px">{{ is_numeric($value)?round((float)$value,2):($value??'—') }}</td>@endforeach</tr>@endforeach
</tbody></table></div>
@foreach(['رشد'=>'positive','افت'=>'negative'] as $label=>$direction)<h2 class="font-bold mt-6 mb-2">صفات {{ $direction==='positive'?'بالاتر':'پایین‌تر' }} از انتظار تیپی</h2><div class="flex flex-wrap gap-3">@foreach($result['traits'] as $t)@if($t['difference']!==null&&($direction==='positive'?$t['difference']>0:$t['difference']<0))<span style="border:1px solid #ddd;padding:8px">{{ $t['title'] }} : {{ $t['difference']>0?'+':'' }}{{ $t['difference'] }}</span>@endif @endforeach</div>@endforeach
<h2 class="font-bold mt-6 mb-2">شاخص‌های ترکیبی اکسل</h2>
<div style="overflow-x:auto"><table class="w-full" style="border-collapse:collapse"><thead><tr><th style="border:1px solid #ccc;padding:7px">شاخص</th><th style="border:1px solid #ccc;padding:7px">مقدار خام</th><th style="border:1px solid #ccc;padding:7px">تعداد اجزا</th></tr></thead><tbody>
@foreach($result['composites'] as $composite)<tr><td style="border:1px solid #ddd;padding:7px">{{ $composite['title'] }}</td><td style="border:1px solid #ddd;padding:7px">{{ $composite['value']??'—' }}</td><td style="border:1px solid #ddd;padding:7px">{{ $composite['source_count'] }}</td></tr>@endforeach
</tbody></table></div>
<h2 class="font-bold mt-6 mb-2">قوت‌ها و ضعف‌های مورد انتظار تیپ</h2>
<div class="flex flex-wrap gap-3"><div><b>قوت‌ها:</b> @foreach($result['innate_strengths'] as $t)<span style="display:inline-block;padding:5px;border:1px solid #ddd;margin:3px">{{ $t['title'] }} ({{ $t['expected_score'] }})</span>@endforeach</div><div><b>ضعف‌ها:</b> @foreach($result['innate_weaknesses'] as $t)<span style="display:inline-block;padding:5px;border:1px solid #ddd;margin:3px">{{ $t['title'] }} ({{ $t['expected_score'] }})</span>@endforeach</div></div>
<div class="mt-4 text-sm">نسخه قواعد: {{ $result['rules_version'] }} | زمان محاسبه: {{ $result['calculated_at'] }}</div>
@foreach($result['warnings'] as $warning)<p class="text-sm">{{ $warning }}</p>@endforeach
<div class="mt-5"><a class="underline" href="{{ route('personality437.short',$client) }}?type={{ $result['type'] }}&percent={{ $result['main_percent'] }}">گزارش مختصر</a></div>
</div>
@endsection
