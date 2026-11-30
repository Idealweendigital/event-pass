@extends('layouts.app')
@section('title', 'انتخاب رویداد')
@section('content')
<header class="mb-4"><span class="text-success fw-semibold">پنل اپراتور</span><h1 class="h3 mt-2 mb-1">انتخاب رویداد</h1><p class="text-secondary mb-0">برای شروع پذیرش، رویداد فعال را انتخاب کنید.</p></header>
<div class="row g-3">
    @forelse($events as $event)
        <div class="col-12 col-md-6">
            <article class="card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3"><span class="badge rounded-pill text-bg-success">فعال</span><span class="text-secondary small">رویداد <span data-persian-number>{{ $loop->iteration }}</span></span></div>
                <h2 class="h5">{{ $event->name }}</h2>
                @if($event->description)<p class="text-secondary mb-3">{{ $event->description }}</p>@endif
                <p class="text-secondary mb-4">تاریخ: <span class="persian-date" data-date="{{ $event->event_date->format('Y-m-d') }}">{{ $event->event_date->format('Y/m/d') }}</span></p>
                <a class="btn btn-primary mt-auto" href="{{ route('operator.scan', $event) }}">شروع پذیرش مهمان</a>
            </article>
        </div>
    @empty
        <div class="col-12"><div class="alert alert-info mb-0">در حال حاضر رویداد فعالی وجود ندارد.</div></div>
    @endforelse
</div>
@endsection
