@extends('layouts.app',['title'=>'خانه مشاور'])
@push('head')<link rel="stylesheet" href="{{ asset('css/portal34.css') }}">@endpush
@section('content')
<div class="ensha-page-heading"><div><h2>سلام {{ \App\Support\CounselorPrivacy::name(auth()->user()) }}</h2><p>{{ $monthLabel }}</p></div></div>
<div class="portal34-metrics">@foreach($metrics as $metric)<section class="ensha-card"><span>{{ $metric['label'] }}</span><strong>{{ number_format($metric['value']) }}</strong></section>@endforeach</div>
<section class="ensha-card portal34-section"><h3>اعلان حضور</h3><p>{{ $activity?'فعالیت شما شروع شده است.':'برای ثبت شروع فعالیت وارد صفحه حضور شوید.' }}</p><a class="ensha-primary-btn" href="{{ route('attendance.index') }}">{{ $activity?'اتمام فعالیت':'شروع فعالیت' }}</a></section>
<section class="ensha-card portal34-section"><h3>نوبت‌های پیشِ رو</h3>@forelse($upcoming as $a)<a class="portal34-row" href="{{ route('counselor.clients.show',$a) }}"><strong>{{ \App\Support\CounselorPrivacy::name($a->client?->user) }}</strong><span>{{ $a->topic?->name }}</span><time data-jalali-datetime="{{ $a->starts_at->toIso8601String() }}">{{ $a->starts_at->format('H:i') }}</time><span>{{ $a->mode==='in_person'?'حضوری':'مجازی' }}</span></a>@empty<p>نوبت پیشِ رو ندارید.</p>@endforelse</section>
<section class="ensha-card portal34-section"><h3>تسویه‌های من</h3>@forelse($settlements as $s)<a class="portal34-row" href="{{ route('settlements.show',$s->public_id) }}"><span>{{ $s->settlement_number }}</span><strong>{{ number_format($s->payable_amount) }} ریال</strong><span>{{ ['draft'=>'پیش‌نویس','approved'=>'تأییدشده','paid'=>'پرداخت‌شده','cancelled'=>'لغوشده'][$s->status]??$s->status }}</span></a>@empty<p>تسویه‌ای ثبت نشده است.</p>@endforelse</section>
@endsection
