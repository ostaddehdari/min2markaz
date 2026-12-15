@extends('layouts.app',['title'=>'جزئیات نوبت'])
@section('content')
<div class="ensha-page-heading"><div><h2>{{ $name }}</h2><p>{{ $appointment->topic_name_snapshot ?: $appointment->topic?->name }} · {{ $appointment->starts_at?->format('Y-m-d H:i') }}</p></div></div>
<section class="ensha-card" style="padding:24px"><h3>اطلاعات نوبت</h3><p>وضعیت: {{ $appointment->status }}</p><p>شیوه جلسه: {{ ['in_person'=>'حضوری','phone'=>'تلفنی','video'=>'ویدیویی'][$appointment->mode]??$appointment->mode }}</p><p style="color:#9a6700">یک خطا در نمایش اطلاعات تکمیلی پرونده شناسایی و برای مدیر فنی ثبت شد. اطلاعات نوبت محفوظ است.</p><a class="ensha-primary-btn" href="{{ route('counselor.reports.show',$appointment) }}">ورود به گزارش جلسه</a></section>
@endsection
