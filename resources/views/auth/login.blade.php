@extends('layouts.app')
@section('title', 'ورود')
@section('content')
<div class="login-shell">
    <section class="card login-card">
        <div class="login-mark" aria-hidden="true">م</div>
        <p class="text-success fw-semibold mb-2">سامانه مدیریت رویداد</p>
        <h1 class="h3 mb-2">خوش آمدید</h1>
        <p class="text-secondary mb-4">برای ادامه، وارد حساب کاربری خود شوید.</p>
        <form method="post" action="{{ route('login.store') }}">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="username">نام کاربری</label>
                <input id="username" class="form-control" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password">رمز عبور</label>
                <input id="password" class="form-control" type="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary w-100">ورود به سامانه</button>
        </form>
    </section>
</div>
@endsection
