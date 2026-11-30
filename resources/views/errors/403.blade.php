@extends('layouts.app')
@section('title','دسترسی غیرمجاز')
@section('content')<div class="card p-5 text-center"><strong class="display-4 text-danger">۴۰۳</strong><h1 class="h4">اجازه دسترسی به این بخش را ندارید.</h1><a class="btn btn-primary align-self-center mt-3" href="{{ auth()->check() ? route('dashboard') : route('login') }}">بازگشت</a></div>@endsection
