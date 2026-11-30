<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Guest;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(): View
    {
        return view('operator.events', ['events' => Event::where('status', 'active')->orderBy('event_date')->get()]);
    }

    public function scan(Event $event): View
    {
        abort_unless($event->status === 'active', 404);

        return view('operator.scan', compact('event'));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['event_id' => ['required', 'integer', 'exists:events,id'], 'uuid' => ['required', 'uuid']]);
        try {
            $attendance = DB::transaction(function () use ($data, $request) {
                $event = Event::query()->whereKey($data['event_id'])->lockForUpdate()->firstOrFail();
                abort_if($event->status !== 'active', 422, 'این رویداد به پایان رسیده است.');
                $guest = Guest::query()->where('event_id', $event->id)->where('uuid', $data['uuid'])->first();
                abort_if($guest === null, 404, 'کد مهمان در این رویداد معتبر نیست.');
                abort_if($guest->attendance()->exists(), 409, 'این مهمان قبلاً وارد شده است');

                return Attendance::create(['guest_id' => $guest->id, 'operator_id' => $request->user()->id, 'checked_in_at' => now()]);
            });
        } catch (QueryException $exception) {
            if (in_array($exception->getCode(), ['23000', '23505'], true)) {
                return response()->json(['message' => 'این مهمان قبلاً وارد شده است'], 409);
            }
            throw $exception;
        }

        return response()->json(['message' => 'حضور با موفقیت ثبت شد', 'next' => 'آماده اسکن مهمان بعدی', 'checked_in_at' => $attendance->checked_in_at->toISOString()]);
    }
}
