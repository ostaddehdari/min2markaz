@extends('layouts.app',['title'=>'پرونده مشاوره ازدواج'])
@section('content')
<div class="ensha-card p-6" dir="rtl">
<h1 class="text-2xl font-bold mb-3">پرونده مشترک مشاوره ازدواج</h1>
<p class="mb-4">نوبت: {{ $appointment->starts_at }} — این صفحه وضعیت هر دو نفر را نمایش می‌دهد؛ گزارش تحلیلی ازدواج فقط از قالب انتخابی گزارش‌ساز تولید می‌شود.</p>
@if($template)<p class="mb-4">قالب انتخاب‌شده: <a class="underline" href="{{ route('assessment-reports.edit',$template) }}">{{ $template->title }} — ورود به طراح و اجرای گزارش</a></p>@else<p>هنوز قالب گزارش ازدواج تعیین نشده است.</p>@endif
<div class="grid md:grid-cols-2 gap-4">
@foreach(['groom_client_id'=>'آقاپسر','bride_client_id'=>'دخترخانم'] as $key=>$label)
@php($client=$clients[$pair->$key])
<div class="border rounded p-4"><h2 class="font-bold mb-3">{{ $label }}: {{ $client->user?->display_name }}</h2>
<a class="underline" href="{{ route('clients.edit',$client) }}">ویرایش پروفایل</a>
<table class="w-full mt-3"><thead><tr><th>آزمون</th><th>وضعیت</th></tr></thead><tbody>
@foreach($codes as $code)@php($test=$tests[$code]??null)@php($runs=$test?($statuses[$client->id.':'.$test->id]??collect()):collect())
<tr><td>{{ $test?->title??$code }}</td><td>{{ $runs->contains('status','submitted')?'انجام شده':($runs->count()?'اختصاص‌یافته / شروع‌شده':'انجام نشده') }}</td></tr>
@endforeach</tbody></table>
<p class="mt-3"><a class="underline" href="{{ route('personality437.short',$client) }}">تحلیل مختصر</a> | <a class="underline" href="{{ route('personality437.detailed',$client) }}">تحلیل مفصل</a></p>
</div>@endforeach
</div><p class="mt-4"><a class="underline" href="{{ route('marriage.index') }}">بازگشت به فهرست نوبت‌های ازدواج</a></p></div>
@endsection
