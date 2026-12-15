@extends('layouts.app',['title'=>'دسترسی مشاوران به آزمون‌ها'])
@section('content')
<h2>دسترسی آزمون‌های {{ $client->user?->display_name }}</h2>
@forelse($assignments as $test)<form class="ensha-card" style="padding:20px;margin:16px 0" method="post" action="{{ route('clients.test-access.save',$client) }}">@csrf<input type="hidden" name="assignment_id" value="{{ $test->id }}"><h3>{{ $test->assessment?->title }}</h3><p>{{ $test->status }}</p>@foreach($counselors as $c)<label style="display:block;padding:8px"><input type="checkbox" name="counselor_ids[]" value="{{ $c->id }}" @checked($grants->where('assignment_id',$test->id)->contains('counselor_id',$c->id))> {{ $c->display_name }}</label>@endforeach<button class="ensha-primary-btn">ذخیره دسترسی</button></form>@empty<p>آزمونی برای این مراجع ثبت نشده است.</p>@endforelse
@endsection
