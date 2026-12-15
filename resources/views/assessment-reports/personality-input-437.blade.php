@extends('layouts.app',['title'=>'تکمیل اطلاعات گزارش شخصیت'])
@section('content')
<div class="ensha-card p-6 max-w-xl mx-auto" dir="rtl"><h1 class="text-xl font-bold mb-3">اطلاعات موردنیاز گزارش من و مردم</h1>
<p class="mb-4">{{ $client->user?->display_name }} — برای نمایش گزارش، تیپ و درصد تیپ اول را مشخص کنید. این اطلاعات در پرونده مراجعه‌کننده ذخیره خواهد شد.</p>
<form method="post" action="{{ route('personality437.save-profile',$client) }}">@csrf<input type="hidden" name="format" value="{{ $format }}"><label class="block mb-3">تیپ اول/دوم<select name="type" class="kt-input w-full" required><option value="">انتخاب</option>@foreach([12,21,24,42,43,34,13,31] as $t)<option value="{{ $t }}" @selected((string)$type===(string)$t)>{{ $t }}</option>@endforeach</select></label>
<label class="block mb-3">درصد تیپ اول <input name="percent" type="number" min="0" max="100" value="{{ $percent }}" class="kt-input w-full" required></label>
<button class="ensha-primary-btn">نمایش گزارش</button></form></div>
@endsection
