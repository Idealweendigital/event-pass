@extends('layouts.app')
@section('title','اسکن مهمان · '.$event->name)
@section('content')
<div class="scan-wrap">
    <div class="scan-heading">
        <div>
            <a href="{{ route('operator.events') }}" class="text-decoration-none">← انتخاب رویداد</a>
            <h1 class="h3 mt-3 mb-0">پذیرش مهمان</h1>
        </div>
        <span class="badge rounded-pill text-bg-success px-3 py-2">پذیرش فعال</span>
    </div>
    <div class="scan-event mb-3"><span class="small text-secondary d-block">رویداد انتخاب‌شده</span><strong>{{ $event->name }}</strong></div>
    <section class="card scan-panel">
        <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h6 mb-0">اسکن کد مهمان</h2><span class="small text-secondary">دوربین پشت گوشی را مقابل QR بگیرید</span></div>
        <div id="reader" aria-label="نمای دوربین برای اسکن کد QR"></div>
        <div class="card scan-status" id="scan-status" aria-live="polite" role="status">برای شروع پذیرش، دکمه فعال‌سازی دوربین را بزنید.</div>
        <button id="start-scan" class="btn btn-primary btn-lg w-100 mt-3">فعال‌سازی دوربین</button>
        <p class="small text-secondary text-center mt-3 mb-0">تصویر دوربین فقط در مرورگر برای خواندن کد استفاده می‌شود.</p>
    </section>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const eventId = {{ $event->id }};
    const scanner = new Html5Qrcode('reader');
    const statusBox = document.getElementById('scan-status');
    const feedbackOverlay = document.createElement('div');
    feedbackOverlay.className = 'scan-feedback-overlay';
    feedbackOverlay.setAttribute('aria-hidden', 'true');
    document.body.append(feedbackOverlay);
    const startButton = document.getElementById('start-scan');
    let pending = false;
    let feedbackTimer;
    let lastUuid = '';
    let lastSeenAt = 0;
    const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
    function show(message, tone = 'info') {
        statusBox.className = `card scan-status text-bg-${tone}`;
        statusBox.textContent = message;
        if (['success', 'warning', 'danger'].includes(tone)) {
            void statusBox.offsetWidth;
            statusBox.classList.add(`scan-flash-${tone}`);
        }
    }
    function setFeedback(state) {
        clearTimeout(feedbackTimer);
        feedbackOverlay.className = `scan-feedback-overlay${state ? ` is-${state}` : ''}`;
        if (state && state !== 'pending') {
            feedbackTimer = setTimeout(() => {
                feedbackOverlay.className = 'scan-feedback-overlay';
            }, 700);
        }
    }
    async function onScan(decodedText) {
        const uuid = decodedText.trim();
        if (pending || (uuid === lastUuid && Date.now() - lastSeenAt < 2500)) return;
        if (!uuidPattern.test(uuid)) { show('کد اسکن‌شده معتبر نیست. لطفاً کد QR مهمان را اسکن کنید.', 'danger'); return; }
        pending = true; lastUuid = uuid; lastSeenAt = Date.now(); show('در حال بررسی مهمان…', 'primary');
        try {
            const request = fetch(@json(route('operator.attendance.store')), {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify({uuid, event_id: eventId})});
            setFeedback('pending');
            const response = await request;
            const result = await response.json();
            if (!response.ok) {
                const isDuplicate = response.status === 409;
                show(result.message || 'ثبت حضور انجام نشد.', isDuplicate ? 'warning' : 'danger');
                setFeedback(isDuplicate ? 'duplicate' : 'error');
            }
            else {
                show(`${result.message} · ${result.next}`, 'success');
                setFeedback('success');
                if (typeof navigator.vibrate === 'function') navigator.vibrate(90);
            }
        } catch {
            show('ارتباط با سرور برقرار نشد. دوباره تلاش کنید.', 'danger');
            setFeedback('error');
        }
        finally { pending = false; }
    }
    startButton.addEventListener('click', async () => {
        startButton.disabled = true; startButton.textContent = 'در حال فعال‌سازی دوربین…';
        try { await scanner.start({facingMode: 'environment'}, {fps: 10, qrbox: {width: 250, height: 250}}, onScan, () => {}); startButton.classList.add('d-none'); show('دوربین آماده است · کد مهمان را مقابل دوربین بگیرید.', 'info'); }
        catch { startButton.disabled = false; startButton.textContent = 'تلاش دوباره برای فعال‌سازی دوربین'; show('دسترسی به دوربین ممکن نیست. اجازه دسترسی مرورگر و اتصال امن HTTPS را بررسی کنید.', 'danger'); }
    });
});
</script>
@endpush
