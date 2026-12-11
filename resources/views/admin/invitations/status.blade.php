@extends('layouts.app')

@section('title', 'وضعیت کارت دعوت · '.$event->name)

@section('content')
<div class="mb-4"><a href="{{ route('admin.invitations.design.edit', $event) }}">بازگشت به طراحی</a><h1 class="h3 mt-2">وضعیت تولید کارت دعوت</h1></div>
<section class="card p-4">
    @if($run)
        <div id="invitation-generation-status" data-status-url="{{ route('admin.invitations.generations.status', [$event, $run]) }}">در حال دریافت وضعیت…</div>
        @if(in_array($run->status, \App\Models\InvitationGenerationRun::ACTIVE_STATUSES, true))
            <form id="invitation-generation-cancel" class="mt-3" method="post" action="{{ route('admin.invitations.generations.cancel', [$event, $run]) }}">
                @csrf
                <button class="btn btn-danger" type="submit">Stop Generation</button>
            </form>
        @endif
    @else
        <p class="mb-0 text-secondary">هنوز تولیدی برای این رویداد انجام نشده است.</p>
    @endif
</section>
@endsection

