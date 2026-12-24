@extends('layouts.app',['title'=>'پیام‌های پرتال مرکز'])
@section('content')
<main dir="rtl"><h1>پیام‌های مراجعه‌کنندگان</h1>
@forelse($messages as $message)
<article style="border:1px solid #ddd;padding:15px;margin:10px 0">
<h2>پرونده {{ $message->client_code }}</h2><p>{{ $message->body }}</p><p>{{ $message->created_at }}</p>
@if($message->status==='unread')
<form method="post" action="{{ route('mind2.portal.inbox.read',[$centre,$message->id]) }}">@csrf<button type="submit">علامت‌گذاری بررسی‌شده</button></form>
@else <p>بررسی شده</p> @endif
</article>
@empty <p>پیامی ثبت نشده است.</p> @endforelse
{{ $messages->links() }}</main>
@endsection
