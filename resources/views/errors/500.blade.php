@extends('layouts.app')
@section('title','خطای سامانه')
@section('content')<div class="card p-5 text-center"><strong class="display-4 text-danger">۵۰۰</strong><h1 class="h4">هنگام پردازش درخواست خطایی رخ داد.</h1><p>لطفاً کمی بعد دوباره تلاش کنید.</p><a class="btn btn-primary align-self-center" href="{{ route('login') }}">بازگشت</a></div>@endsection
