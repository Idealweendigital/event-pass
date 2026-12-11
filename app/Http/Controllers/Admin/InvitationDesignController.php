<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreInvitationDesignRequest;
use App\Models\Event;
use App\Models\EventInvitationDesign;
use App\Models\InvitationGenerationRun;
use App\Services\InvitationRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class InvitationDesignController extends Controller
{
    public function edit(Event $event, InvitationRenderer $renderer): View
    {
        $design = $event->invitationDesign;
        $configuration = array_replace_recursive($this->defaultConfiguration(), $design?->configuration ?? []);
        $latestRun = $event->invitationGenerationRuns()->latest()->first();
        $activeRun = $event->invitationGenerationRuns()
            ->whereIn('status', InvitationGenerationRun::ACTIVE_STATUSES)
            ->latest()
            ->first();
        $otherEventActiveRunCount = InvitationGenerationRun::query()
            ->where('event_id', '!=', $event->id)
            ->whereIn('status', InvitationGenerationRun::ACTIVE_STATUSES)
            ->count();
        $rendererError = null;

        try {
            $renderer->assertAvailable();
        } catch (Throwable $exception) {
            $rendererError = $exception->getMessage();
        }

        return view('admin.invitations.design', compact('event', 'design', 'configuration', 'rendererError', 'latestRun', 'activeRun', 'otherEventActiveRunCount'));
    }

    public function store(StoreInvitationDesignRequest $request, Event $event): RedirectResponse
    {
        $design = $event->invitationDesign;
        $file = $request->file('template');
        $attributes = [
            'event_id' => $event->id,
            'configuration' => $request->validated('configuration'),
        ];

        if ($file !== null) {
            $dimensions = getimagesize($file->getRealPath());
            abort_unless(is_array($dimensions) && isset($dimensions[0], $dimensions[1]), 422, 'تصویر الگوی دعوت معتبر نیست.');
            $templateHash = hash_file('sha256', $file->getRealPath());
            if ($templateHash === false) {
                throw new RuntimeException('Unable to verify the invitation template file.');
            }

            $path = $file->storeAs(
                'events/'.$event->id.'/invitation-template',
                Str::uuid().'.'.$file->extension(),
                'local',
            );
            if ($path === false) {
                throw new RuntimeException('Unable to store the invitation template file.');
            }

            $attributes += [
                'template_path' => $path,
                'template_mime_type' => (string) $file->getMimeType(),
                'template_width' => $dimensions[0],
                'template_height' => $dimensions[1],
                'template_hash' => $templateHash,
            ];
        } elseif ($design === null) {
            return back()->withErrors(['template' => 'انتخاب تصویر الگوی دعوت الزامی است.']);
        }

        EventInvitationDesign::updateOrCreate(['event_id' => $event->id], $attributes);

        return redirect()->route('admin.invitations.design.edit', $event)->with('success', 'تنظیمات کارت دعوت ذخیره شد.');
    }

    public function template(Event $event): BinaryFileResponse
    {
        $design = $event->invitationDesign;
        abort_unless($design !== null && Storage::disk('local')->exists($design->template_path), 404);

        $response = response()->file(Storage::disk('local')->path($design->template_path), [
            'Content-Type' => $design->template_mime_type,
            'Content-Disposition' => 'inline; filename="invitation-template"',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    private function defaultConfiguration(): array
    {
        return [
            'first_name' => ['x' => 0.5, 'y' => 0.4, 'font_size' => 48, 'font_family' => 'Vazirmatn', 'color' => '#000000', 'opacity' => 1],
            'last_name' => ['x' => 0.5, 'y' => 0.5, 'font_size' => 48, 'font_family' => 'Vazirmatn', 'color' => '#000000', 'opacity' => 1],
            'full_name' => [
                'enabled' => false,
                'gender_enabled' => false,
                'prefix' => '',
                'suffix' => '',
                'male_prefix' => '',
                'male_suffix' => '',
                'female_prefix' => '',
                'female_suffix' => '',
                'x' => 0.5,
                'y' => 0.45,
                'font_size' => 48,
                'font_family' => 'Vazirmatn',
                'color' => '#000000',
                'opacity' => 1,
            ],
            'qr' => ['x' => 0.8, 'y' => 0.78, 'width' => 0.15, 'height' => 0.15],
        ];
    }
}
