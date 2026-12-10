@extends('layouts.app')
@section('title', 'مهمانان '.$event->name)
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div><a href="{{ route('admin.events.index') }}" class="text-decoration-none">رویدادها</a><h1 class="h3 mt-2 mb-0">{{ $event->name }} · مهمانان</h1></div>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="{{ route('admin.import.create', $event) }}">ورود از اکسل</a><a class="btn btn-outline-primary" href="{{ route('admin.invitations.design.edit', $event) }}">کارت دعوت</a><a class="btn btn-primary" href="#new-guest">افزودن مهمان</a></div>
</div>
<section class="card p-3 p-md-4 mb-3" id="new-guest">
    <h2 class="h5 mb-3">ثبت مهمان جدید</h2>
    <form class="row g-3" method="post" action="{{ route('admin.guests.store', $event) }}">
        @csrf
        @foreach(['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'phone' => 'شماره تماس', 'job' => 'شغل'] as $field => $label)
            <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="new-{{ $field }}">{{ $label }}</label><input id="new-{{ $field }}" class="form-control" name="{{ $field }}" placeholder="{{ $label }}"></div>
        @endforeach
        <div class="col-12 col-sm-6 col-lg-3"><label class="form-label" for="new-gender">جنسیت</label><select id="new-gender" class="form-select" name="gender"><option value="">انتخاب نشده</option><option value="male">مرد</option><option value="female">زن</option></select></div>
        <div class="col-12"><button class="btn btn-primary" @disabled($event->status !== 'active')>ثبت مهمان</button>
            @if($event->status !== 'active')<small class="text-danger me-2">رویداد پایان‌یافته است و پذیرش مهمان جدید امکان‌پذیر نیست.</small>@endif
        </div>
    </form>
</section>
<form class="card p-3 mb-3" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-6"><label for="guest-search" class="form-label">جست‌وجو</label><input id="guest-search" class="form-control" name="q" value="{{ request('q') }}" placeholder="نام، نام خانوادگی یا شماره تماس"></div>
        <div class="col-8 col-md-3"><label for="guest-status" class="form-label">وضعیت حضور</label><select id="guest-status" class="form-select" name="status"><option value="">همه وضعیت‌ها</option><option value="present" @selected(request('status') === 'present')>حاضر</option><option value="absent" @selected(request('status') === 'absent')>غایب</option></select></div>
        <div class="col-4 col-md-3 d-grid"><button class="btn btn-outline-primary">اعمال فیلتر</button></div>
    </div>
</form>
<section class="card">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 px-md-4 pt-3"><h2 class="h5 mb-0">فهرست مهمانان</h2><span class="small text-secondary">{{ $guests->total() }} مهمان</span></div>
    <div class="table-responsive mt-2"><table class="table align-middle"><thead><tr><th scope="col">ردیف</th><th scope="col">نام</th><th scope="col">نام خانوادگی</th><th scope="col">جنسیت</th><th scope="col">شماره تماس</th><th scope="col">شغل</th><th scope="col">حضور</th><th scope="col">اپراتور پذیرش</th><th scope="col">مدیریت</th></tr></thead><tbody>
        @forelse($guests as $guest)
            <tr>
                <td><span data-persian-number>{{ $guests->firstItem() + $loop->index }}</span></td><td>{{ $guest->first_name }}</td><td>{{ $guest->last_name }}</td><td>{{ $guest->gender === 'male' ? 'مرد' : ($guest->gender === 'female' ? 'زن' : '') }}</td><td dir="ltr" class="text-end">{{ $guest->phone }}</td><td>{{ $guest->job }}</td>
                <td><span class="badge {{ $guest->attendance ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $guest->attendance ? 'حاضر' : 'غایب' }}</span></td>
                <td>{{ $guest->attendance?->operator?->first_name }} {{ $guest->attendance?->operator?->last_name }}</td>
                <td><div class="d-flex flex-wrap align-items-center gap-1">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.guests.qr', [$event, $guest]) }}">کد QR</a>
                    @if($hasInvitationDesign)<a class="btn btn-sm btn-outline-success" href="{{ route('admin.guests.invitation', [$event, $guest]) }}">مشاهده کارت دعوت</a>@endif
                    <details class="d-inline-block"><summary class="btn btn-sm btn-outline-secondary">ویرایش</summary><form class="position-absolute bg-white border rounded shadow p-3" style="z-index:2;min-width:260px" method="post" action="{{ route('admin.guests.update', [$event, $guest]) }}">@csrf @method('put')@foreach(['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'phone' => 'شماره تماس', 'job' => 'شغل'] as $field => $label)<label class="form-label mt-2">{{ $label }}</label><input class="form-control" name="{{ $field }}" value="{{ $guest->$field }}">@endforeach<label class="form-label mt-2">جنسیت</label><select class="form-select" name="gender"><option value="">انتخاب نشده</option><option value="male" @selected($guest->gender === 'male')>مرد</option><option value="female" @selected($guest->gender === 'female')>زن</option></select><button class="btn btn-primary btn-sm mt-3">ذخیره</button></form></details>
                    <form method="post" action="{{ route('admin.guests.destroy', [$event, $guest]) }}" onsubmit="return confirm('مهمان حذف شود؟')">@csrf @method('delete')<button class="btn btn-sm btn-outline-danger">حذف</button></form>
                </div></td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center p-4 text-secondary">مهمانی یافت نشد.</td></tr>
        @endforelse
    </tbody></table></div>
    <div class="p-3">{{ $guests->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
</section>
@endsection
