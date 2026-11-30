@extends('layouts.app')
@section('title','نشست منقضی شده است')
@section('content')<div class="card p-5 text-center"><h1 class="h4">نشست شما منقضی شده است.</h1><p>صفحه را تازه‌سازی کنید و دوباره تلاش کنید.</p><a class="btn btn-primary align-self-center" href="{{ route('login') }}">ورود دوباره</a></div>@endsection
