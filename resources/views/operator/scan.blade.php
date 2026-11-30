@extends('layouts.app')
@section('title','اسکن مهمان · '.$event->name)
@section('content')
<div class="scan-wrap"><a href="{{ route('operator.events') }}" class="text-decoration-none">← انتخاب رویداد دیگر</a><h1 class="h4 mt-3">پذیرش مهمان</h1><p class="text-secondary">{{ $event->name }}</p><div id="reader" class="bg-white"></div><div class="card scan-status p-3 mt-3 text-center" id="scan-status" aria-live="polite">برای فعال‌کردن دوربین، دکمه شروع را بزنید.</div><button id="start-scan" class="btn btn-primary btn-lg w-100 mt-3">شروع دوربین</button><p class="small text-secondary mt-3">تصویر دوربین فقط در مرورگر برای خواندن کد استفاده می‌شود.</p></div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const eventId = {{ $event->id }};
    const scanner = new Html5Qrcode('reader');
    const statusBox = document.getElementById('scan-status');
    const startButton = document.getElementById('start-scan');
    let pending = false;
    let lastUuid = '';
    let lastSeenAt = 0;
    const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
    function show(message, tone = 'info') { statusBox.className = `card scan-status p-3 mt-3 text-center text-bg-${tone}`; statusBox.textContent = message; }
    async function onScan(decodedText) {
        const uuid = decodedText.trim();
        if (pending || (uuid === lastUuid && Date.now() - lastSeenAt < 2500)) return;
        if (!uuidPattern.test(uuid)) { show('کد اسکن‌شده معتبر نیست. لطفاً کد QR مهمان را اسکن کنید.', 'danger'); return; }
        pending = true; lastUuid = uuid; lastSeenAt = Date.now(); show('در حال بررسی مهمان…', 'primary');
        try {
            const response = await fetch(@json(route('operator.attendance.store')), {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content}, body: JSON.stringify({uuid, event_id: eventId})});
            const result = await response.json();
            if (!response.ok) { show(result.message || 'ثبت حضور انجام نشد.', response.status === 409 ? 'warning' : 'danger'); }
            else { show(`${result.message} · ${result.next}`, 'success'); }
        } catch { show('ارتباط با سرور برقرار نشد. دوباره تلاش کنید.', 'danger'); }
        finally { pending = false; }
    }
    startButton.addEventListener('click', async () => {
        startButton.disabled = true; startButton.textContent = 'در حال فعال‌سازی دوربین…';
        try { await scanner.start({facingMode: 'environment'}, {fps: 10, qrbox: {width: 250, height: 250}}, onScan, () => {}); startButton.classList.add('d-none'); show('دوربین فعال است؛ کد مهمان را مقابل دوربین بگیرید.', 'info'); }
        catch { startButton.disabled = false; startButton.textContent = 'تلاش دوباره برای شروع دوربین'; show('دسترسی به دوربین ممکن نیست. اجازه دسترسی مرورگر و اتصال امن HTTPS را بررسی کنید.', 'danger'); }
    });
});
</script>
@endpush
