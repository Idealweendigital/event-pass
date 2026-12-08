@extends('layouts.app')

@section('title', 'وضعیت کارت دعوت · '.$event->name)

@section('content')
<div class="mb-4"><a href="{{ route('admin.invitations.design.edit', $event) }}">بازگشت به طراحی</a><h1 class="h3 mt-2">وضعیت تولید کارت دعوت</h1></div>
<section class="card p-4">
    @if($run)
        <div id="invitation-generation-status" data-status-url="{{ route('admin.invitations.generations.status', [$event, $run]) }}">در حال دریافت وضعیت…</div>
    @else
        <p class="mb-0 text-secondary">هنوز تولیدی برای این رویداد انجام نشده است.</p>
    @endif
</section>
@endsection

