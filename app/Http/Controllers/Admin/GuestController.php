<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Guest;
use App\Services\InvitationRenderer;
use chillerlan\QRCode\QRCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class GuestController extends Controller
{
    public function index(Request $request, Event $event): View
    {
        $guests = $event->guests()->with('attendance.operator')->when($request->filled('q'), function ($query) use ($request) {
            $term = $request->string('q')->toString();
            $query->where(fn ($q) => $q->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"));
        })->when($request->input('status') === 'present', fn ($q) => $q->has('attendance'))->when($request->input('status') === 'absent', fn ($q) => $q->doesntHave('attendance'))->orderBy('id')->paginate(25)->withQueryString();
        $hasInvitationDesign = $event->invitationDesign !== null;

        return view('admin.guests.index', compact('event', 'guests', 'hasInvitationDesign'));
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->status === 'active', 403);
        $event->guests()->create(['uuid' => (string) Str::uuid(), ...$this->validated($request, $event)]);

        return back()->with('success', 'مهمان ایجاد شد.');
    }

    public function update(Request $request, Event $event, Guest $guest): RedirectResponse
    {
        abort_unless($guest->event_id === $event->id, 404);
        $guest->update($this->validated($request, $event, $guest));

        return back()->with('success', 'اطلاعات مهمان به‌روزرسانی شد.');
    }

    public function destroy(Event $event, Guest $guest): RedirectResponse
    {
        abort_unless($guest->event_id === $event->id, 404);
        $guest->delete();

        return back()->with('success', 'مهمان حذف شد.');
    }

    public function qr(Event $event, Guest $guest): View
    {
        abort_unless($guest->event_id === $event->id, 404);
        $qr = (new QRCode)->render($guest->uuid);

        return view('admin.guests.qr', compact('event', 'guest', 'qr'));
    }

    public function invitation(Event $event, Guest $guest, InvitationRenderer $renderer): BinaryFileResponse
    {
        abort_unless($guest->event_id === $event->id, 404);
        $design = $event->invitationDesign;
        abort_unless($design !== null, 404);

        $outputPath = tempnam(sys_get_temp_dir(), 'event-invitation-');
        if ($outputPath === false) {
            throw new RuntimeException('Unable to create a temporary invitation image file.');
        }

        try {
            $renderer->render($design, $guest, $outputPath);
        } catch (Throwable $exception) {
            if (is_file($outputPath)) {
                unlink($outputPath);
            }

            throw $exception;
        }

        $response = response()->file($outputPath, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="invitation-'.$guest->uuid.'.png"',
        ]);
        $response->deleteFileAfterSend(true);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    private function validated(Request $request, Event $event, ?Guest $guest = null): array
    {
        $phone = $request->input('phone');
        $request->merge(['phone' => is_string($phone) && trim($phone) !== '' ? trim($phone) : $phone]);
        $data = $request->validate(['first_name' => ['nullable', 'string', 'max:255'], 'last_name' => ['nullable', 'string', 'max:255'], 'gender' => ['nullable', Rule::in(['male', 'female'])], 'phone' => ['nullable', 'string', 'max:255', Rule::unique('guests', 'phone')->where('event_id', $event->id)->ignore($guest?->id)], 'job' => ['nullable', 'string', 'max:255']]);
        $data['phone'] = filled($data['phone'] ?? null) ? trim($data['phone']) : null;

        return $data;
    }
}
