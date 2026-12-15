@extends('layouts.app',['title'=>'ممیزی پاسخ‌های من و مردم'])
@push('head')
<style>
.pa{direction:rtl;max-width:1450px;margin:auto}.pa h1{font-size:1.55rem;color:#1e304b;margin:0 0 8px}.pa small,.pa .muted{color:#66758a}.pa header,.pa .panel{background:#fff;border:1px solid #e1e8ef;border-radius:14px;padding:18px;margin-bottom:15px}.pa .top{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center}.pa .chips{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}.pa .chip{padding:10px 14px;border:1px solid #dde6f0;border-radius:10px;background:#f8fafc}.pa .chip b{display:block;color:#243a55;font-size:1.15rem}.pa .scroll{overflow:auto}.pa table{min-width:1000px;width:100%;border-collapse:collapse;text-align:right}.pa th,.pa td{padding:11px 9px;vertical-align:top;border-bottom:1px solid #edf0f5;font-size:.83rem}.pa th{background:#f7f9fb;color:#475569}.pa .ok{color:#12764e;font-weight:700}.pa .warn{color:#ab6220;font-weight:700}.pa .bad{color:#a12d33;font-weight:700}.pa a{color:#25588b}.pa .button{border-radius:9px;background:#1d486c;color:#fff;padding:9px 15px;text-decoration:none;border:0;display:inline-block}.pa .danger{background:#933a31}.pa details{margin-top:8px}.pa summary{cursor:pointer;color:#47617a}.pa .hint{background:#f7f9fc;border-radius:9px;padding:11px 13px}.pa label{margin:0 8px}.pa input{vertical-align:middle}
</style>
@endpush
@section('content')
<main class="pa">
<header><div class="top"><div><h1>ممیزی پاسخ‌های تست «من» و «مردم»</h1><div class="muted">مرکز {{ $centre }} — بررسی تمام اجراهای ثبت‌شده، بدون تغییر پاسخ‌ها</div></div><div><a href="{{ route('marriage.test-takers') }}">همه آزمون‌دهندگان</a> · <a href="{{ route('assessment-reports.personality-answer-audit',['centre_id'=>$centre,'format'=>'csv']) }}">دریافت CSV کامل</a></div></div>
<div class="chips">@foreach($summary as $item)<div class="chip"><small>{{ $item->code==='GF-PERSONALITY-SELF'?'تست من':'تست مردم' }}</small><b>{{ $item->clients }} نفر / {{ $item->attempts }} اجرا</b></div>@endforeach</div>
<div class="hint">شماره اصلی سؤال از <code>gravity_field_id</code> خوانده می‌شود. عناصر چیدمانی در شمارش سؤال‌ها منظور نمی‌شوند. برای تحلیل مرجع، سؤال‌های منبع ۱ تا ۷۴ لازم‌اند؛ وضعیت سؤال ۷۵ نیز جداگانه ممیزی می‌شود.</div></header>
@if(session('personality_audit_result'))@php($r=session('personality_audit_result'))<div class="panel"><strong>نتیجه ترمیم آزمایشی</strong><p>بررسی‌شده: {{ $r['examined'] }} · نشان‌دار آزمایشی: {{ $r['demo'] }} · پاسخ اصلاح‌شده: {{ $r['updated'] }} · پاسخ افزوده‌شده: {{ $r['created'] }} · حل‌نشده: {{ $r['unresolved'] }}</p></div>@endif
<section class="panel"><div class="top"><div><b>وضعیت رکوردهای آزمون</b><p class="muted">در هر ردیف تعداد سؤال‌های نسخه، تعداد پاسخ‌های ذخیره‌شده و پاسخ‌های عددی قابل محاسبه نمایش داده شده است.</p></div></div>
<div class="scroll"><table><thead><tr><th>مراجع / پرونده</th><th>آزمون</th><th>سؤال نسخه / واقعی</th><th>پاسخ ذخیره‌شده</th><th>پاسخ عددی</th><th>نقص موردنیاز گزارش</th><th>منبع نگاشت</th><th>نوع داده</th><th>گزارش</th></tr></thead><tbody>
@forelse($rows as $row)@php($a=$row['attempt'])@php($d=$row['diagnostic'])<tr>
<td><b>{{ $a->client?->user?->display_name ?? '—' }}</b><div class="muted">{{ $a->client?->client_code }} · {{ $a->public_id }}</div></td>
<td>{{ $a->assessment?->code==='GF-PERSONALITY-SELF'?'من':'مردم' }}<div class="muted">{{ $a->status }}</div></td>
<td>{{ $d['version_fields'] }} / {{ $d['defined_questions'] }}@if($d['layout_fields'])<div class="muted">{{ $d['layout_fields'] }} عنصر چیدمانی</div>@endif @if($d['extra_non_scale_fields'])<div class="muted">{{ $d['extra_non_scale_fields'] }} فیلد توضیحی اضافی</div>@endif @if($d['ignored_extra_fields'])<div class="muted">{{ $d['ignored_extra_fields'] }} مورد اضافی کنار گذاشته‌شده</div>@endif</td>
<td>{{ $d['stored_responses'] }}</td><td>{{ $d['recognized_answers'] }}</td>
<td>@if(count($d['report_missing']))<span class="bad">{{ implode('، ',$d['report_missing']) }}</span>@else<span class="ok">کامل برای گزارش</span>@endif
@if(count($d['unrecognized_details']))<details><summary>پاسخ‌های غیرعددی</summary>@foreach($d['unrecognized_details'] as $detail)<div>سؤال {{ $detail['number'] }} — {{ $detail['type'] }} ({{ $detail['method'] }})</div>@endforeach</details>@endif</td>
<td><code>{{ $d['mapping_mode'] }}</code></td><td>{{ $row['demo']?'آزمایشی 0.43':'بدون نشانگر آزمایشی' }}</td>
<td>@if($a->client)<a href="{{ route('personality437.short',$a->client) }}">مختصر</a> · <a href="{{ route('personality437.detailed',$a->client) }}">مفصل</a>@endif</td>
</tr>@empty<tr><td colspan="9">هیچ اجرایی از تست‌های من یا مردم در این مرکز پیدا نشد.</td></tr>@endforelse
</tbody></table></div><div class="mt-3">{{ $attempts->links() }}</div></section>
<section class="panel"><h2 style="font-size:1.12rem">ترمیم ایمن داده‌های آزمایشی</h2><p class="muted">این عملیات فقط پرونده‌های شناخته‌شده <code>DEMO043-*</code> را که در داده‌ها نشانگر <code>demo_043</code> دارند، بررسی می‌کند. اگر پاسخ غیرعددی یا مفقود باشد و سؤال از نوع پنج‌گزینه‌ای باشد، همان انتخاب قطعی تولیدکننده داده نمونه بازسازی می‌شود. سایر پاسخ‌ها و پرونده‌های واقعی تغییر نمی‌کنند.</p>
<form method="POST" action="{{ route('assessment-reports.personality-answer-audit.repair') }}">@csrf<input type="hidden" name="centre_id" value="{{ $centre }}"><label><input type="checkbox" name="confirm" value="1" required> تأیید می‌کنم این رکوردها آزمایشی‌اند و از دیتابیس نسخه پشتیبان دارم.</label><button class="button danger" type="submit" onclick="return confirm('فقط پاسخ‌های نشان‌دار آزمایشی بررسی و در صورت لزوم بازسازی شوند؟')">ترمیم پاسخ‌های آزمایشی</button></form>
<p class="muted">اگر رکوردی نشانگر آزمایشی ندارد یا سؤال پنج‌گزینه‌ای نیست، خودکار دستکاری نمی‌شود. برای بررسی دقیق، CSV را دریافت کنید.</p></section>
</main>
@endsection
