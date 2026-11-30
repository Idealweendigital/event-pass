<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'مدیریت مهمانان رویداد')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<nav class="navbar">
    <div class="container d-flex justify-content-between align-items-center">
        <a class="navbar-brand text-success text-decoration-none" href="{{ route('dashboard') }}">مهمان‌یار</a>
        @auth
            <div class="d-flex align-items-center gap-3">
                @if(auth()->user()->role === 'admin')
                    <div class="d-none d-md-flex gap-3"><a class="text-decoration-none" href="{{ route('admin.events.index') }}">رویدادها</a><a class="text-decoration-none" href="{{ route('admin.operators.index') }}">اپراتورها</a></div>
                @else
                    <a class="d-none d-md-inline text-decoration-none" href="{{ route('operator.events') }}">پذیرش مهمان</a>
                @endif
                <span class="d-none d-sm-inline text-secondary">{{ auth()->user()->first_name }} {{ auth()->user()->last_name }}</span>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-outline-secondary btn-sm">خروج</button></form>
            </div>
        @endauth
    </div>
</nav>
<main class="page-shell">
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
