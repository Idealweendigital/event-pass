@extends('layouts.app')
@section('title','صفحه پیدا نشد')
@section('content')<div class="card p-5 text-center"><strong class="display-4 text-secondary">۴۰۴</strong><h1 class="h4">صفحه یا رویداد موردنظر پیدا نشد.</h1><a class="btn btn-primary align-self-center mt-3" href="{{ auth()->check() ? route('dashboard') : route('login') }}">بازگشت</a></div>@endsection
