@extends('layouts.app')
@section('title','گزارش '.$event->name)
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4"><h1 class="h3">گزارش حضور · {{ $event->name }}</h1><a class="btn btn-primary" href="{{ route('admin.events.export',$event) }}">خروجی اکسل</a></div>
<div class="row g-3"><div class="col-sm-6 col-lg-3"><div class="card p-4"><span class="text-secondary">کل مهمانان</span><strong class="fs-3">{{ $total }}</strong></div></div><div class="col-sm-6 col-lg-3"><div class="card p-4"><span class="text-secondary">حاضر</span><strong class="fs-3 text-success">{{ $present }}</strong></div></div><div class="col-sm-6 col-lg-3"><div class="card p-4"><span class="text-secondary">غایب</span><strong class="fs-3 text-danger">{{ $absent }}</strong></div></div><div class="col-sm-6 col-lg-3"><div class="card p-4"><span class="text-secondary">درصد حضور</span><strong class="fs-3">{{ $percentage }}٪</strong></div></div></div>
<p class="text-secondary mt-4">گزارش اکسل شامل تمام مهمانان، وضعیت حضور، زمان پذیرش و نام اپراتور است.</p>
@endsection
