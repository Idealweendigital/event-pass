@extends('layouts.app')

@section('title', 'کارت دعوت · '.$event->name)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div><a href="{{ route('admin.guests.index', $event) }}" class="text-decoration-none">بازگشت به مهمانان</a><h1 class="h3 mt-2 mb-0">کارت دعوت · {{ $event->name }}</h1></div>
    @if($design)<a class="btn btn-outline-secondary" href="{{ route('admin.invitations.generations.latest', $event) }}">وضعیت آخرین تولید</a>@endif
</div>

@if($rendererError)
    <div class="alert alert-warning" role="alert"><strong>رندر کارت دعوت آماده نیست.</strong><br>{{ $rendererError }}<br><small>در ویندوز باید PHP Imagick و ImageMagick سازگار با Pango/libraqm نصب شود.</small></div>
@endif

<form id="invitation-design-form" class="card p-3 p-md-4 mb-3" method="post" enctype="multipart/form-data" action="{{ route('admin.invitations.design.store', $event) }}">
    @csrf
    <h2 class="h5 mb-3">الگوی کارت دعوت</h2>
    <label class="form-label" for="template">تصویر الگو (PNG یا JPEG)</label>
    <input id="template" class="form-control mb-2" type="file" name="template" accept="image/png,image/jpeg" @required(!$design)>
    @if($design)<small class="text-secondary d-block mb-3">تصویر فعلی: {{ $design->template_width }} × {{ $design->template_height }} پیکسل. فایل اصلی تغییر نمی‌کند.</small>@endif

    <script>window.invitationConfiguration = {{ Js::from($configuration) }};</script>
    <div class="invitation-editor-shell mt-3">
        <div id="invitation-editor" @class(['invitation-editor', 'd-none' => ! $design]) data-width="{{ $design?->template_width ?? 0 }}" data-height="{{ $design?->template_height ?? 0 }}">
            <img @if($design) src="{{ route('admin.invitations.template', $event) }}" @endif alt="پیش‌نمایش الگوی کارت دعوت">
            <div class="invitation-element invitation-text-element" data-element="first_name">نام مهمان</div>
            <div class="invitation-element invitation-text-element" data-element="last_name">نام خانوادگی</div>
            <div class="invitation-element invitation-qr-element" data-element="qr">QR</div>
        </div>
        <p id="invitation-preview-error" class="small text-danger d-none" role="alert">پیش‌نمایش تصویر قابل بارگذاری نیست. یک تصویر PNG یا JPEG معتبر انتخاب کنید.</p>
        <p class="small text-secondary mt-2 mb-0">سه عنصر را روی تصویر بکشید. مختصات نسبت به ابعاد اصلی تصویر ذخیره می‌شوند.</p>
    </div>

    <div class="row g-3 mt-2">
        @foreach(['first_name' => 'نام', 'last_name' => 'نام خانوادگی'] as $element => $label)
            <div class="col-12 col-lg-6">
                <fieldset class="border rounded p-3 h-100">
                    <legend class="float-none w-auto px-2 fs-6">{{ $label }}</legend>
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label" for="{{ $element }}-font-size">اندازه قلم</label><input id="{{ $element }}-font-size" class="form-control" type="number" min="8" max="400" data-setting="{{ $element }}.font_size"></div>
                        <div class="col-6"><label class="form-label" for="{{ $element }}-color">رنگ</label><input id="{{ $element }}-color" class="form-control form-control-color w-100" type="color" data-setting="{{ $element }}.color"></div>
                        <div class="col-12"><label class="form-label" for="{{ $element }}-opacity">شفافیت</label><input id="{{ $element }}-opacity" class="form-range" type="range" min="0" max="1" step="0.01" data-setting="{{ $element }}.opacity"></div>
                    </div>
                </fieldset>
            </div>
        @endforeach
        <div class="col-12 col-lg-6">
            <fieldset class="border rounded p-3 h-100">
                <legend class="float-none w-auto px-2 fs-6">QR مهمان</legend>
                <div class="row g-2">
                    <div class="col-6"><label class="form-label" for="qr-width">اندازه</label><input id="qr-width" class="form-control" type="number" min="0.01" max="1" step="0.01" data-setting="qr.width"></div>
                </div>
            </fieldset>
        </div>
    </div>

    @foreach(['first_name', 'last_name'] as $element)
        <input type="hidden" name="configuration[{{ $element }}][x]" data-hidden-setting="{{ $element }}.x">
        <input type="hidden" name="configuration[{{ $element }}][y]" data-hidden-setting="{{ $element }}.y">
        <input type="hidden" name="configuration[{{ $element }}][font_size]" data-hidden-setting="{{ $element }}.font_size">
        <input type="hidden" name="configuration[{{ $element }}][color]" data-hidden-setting="{{ $element }}.color">
        <input type="hidden" name="configuration[{{ $element }}][opacity]" data-hidden-setting="{{ $element }}.opacity">
    @endforeach
    @foreach(['x', 'y', 'width', 'height'] as $setting)
        <input type="hidden" name="configuration[qr][{{ $setting }}]" data-hidden-setting="qr.{{ $setting }}">
    @endforeach
    <button class="btn btn-primary mt-3">ذخیره تنظیمات</button>
</form>

@if($design)
    <section class="card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h5 mb-1">تولید کارت مهمانان</h2><p class="small text-secondary mb-0">برای هر مهمان یک PNG با ابعاد اصلی تصویر تولید و سپس ZIP می‌شود.</p></div>
            <form method="post" action="{{ route('admin.invitations.generate', $event) }}">@csrf<button class="btn btn-success" @disabled($rendererError)>شروع تولید</button></form>
        </div>
        @if($latestRun)
            <div id="invitation-generation-status" class="mt-3" data-status-url="{{ route('admin.invitations.generations.status', [$event, $latestRun]) }}" data-download-url="{{ $latestRun->status === 'completed' ? route('admin.invitations.download', [$event, $latestRun]) : '' }}">در حال دریافت وضعیت…</div>
        @endif
    </section>
@endif
@endsection

