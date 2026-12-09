<?php

namespace App\Http\Controllers\Admin;

use App\Exports\EventReportExport;
use App\Exports\GuestTemplateExport;
use App\Http\Controllers\Controller;
use App\Imports\GuestImport;
use App\Models\Event;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class ImportController extends Controller
{
    public function create(Event $event): View
    {
        return view('admin.import.create', compact('event'));
    }

    public function template(): mixed
    {
        return Excel::download(new GuestTemplateExport, 'guest-template.xlsx');
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->status === 'active', 403);
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240']]);
        $headingFormatter = config('excel.imports.heading_row.formatter', 'slug');
        HeadingRowFormatter::default(HeadingRowFormatter::FORMATTER_NONE);
        try {
            $rows = Excel::toCollection(new GuestImport, $request->file('file'))->first();
        } finally {
            HeadingRowFormatter::default($headingFormatter);
        }
        if ($rows === null || $rows->isEmpty()) {
            return back()->withErrors(['file' => 'فایل دارای داده نیست.']);
        }
        $headers = array_keys($rows->first()->toArray());
        $requiredHeaders = ['first_name', 'last_name', 'phone', 'job'];
        $missing = array_diff($requiredHeaders, $headers);
        if ($missing !== []) {
            return back()->withErrors(['file' => 'ستون‌های الزامی یافت نشد: '.implode(', ', $missing)]);
        }
        $errors = [];
        $batchPhones = [];
        $prepared = [];
        foreach ($rows as $index => $row) {
            $data = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row->toArray());
            if (collect($data)->every(fn ($value) => $value === null || $value === '')) {
                continue;
            }
            $phone = filled($data['phone'] ?? null) ? (string) $data['phone'] : null;
            $rowNumber = $index + 2;
            foreach ($requiredHeaders as $field) {
                $value = $data[$field] ?? null;
                if ($value !== null && $value !== '' && (! is_scalar($value) || mb_strlen((string) $value) > 255)) {
                    $errors[] = "ردیف {$rowNumber}: مقدار ستون {$field} باید حداکثر ۲۵۵ نویسه باشد.";
                }
            }
            $gender = $data['gender'] ?? null;
            if ($gender !== null && $gender !== '' && (! is_string($gender) || ! in_array($gender, ['male', 'female'], true))) {
                $errors[] = "ردیف {$rowNumber}: مقدار ستون gender باید male یا female باشد.";
            }
            $gender = $gender === '' ? null : $gender;
            if ($phone !== null && isset($batchPhones[$phone])) {
                $errors[] = "ردیف {$rowNumber}: شماره {$phone} در فایل تکراری است (ردیف {$batchPhones[$phone]}).";
            }
            if ($phone !== null) {
                $batchPhones[$phone] = $rowNumber;
            }
            $prepared[] = ['event_id' => $event->id, 'uuid' => (string) Str::uuid(), 'first_name' => $data['first_name'] ?: null, 'last_name' => $data['last_name'] ?: null, 'gender' => $gender, 'phone' => $phone, 'job' => $data['job'] ?: null, 'created_at' => now(), 'updated_at' => now()];
        }
        if ($batchPhones !== []) {
            $existing = $event->guests()->whereIn('phone', array_keys($batchPhones))->pluck('phone')->all();
            foreach ($existing as $phone) {
                $errors[] = "ردیف {$batchPhones[$phone]}: شماره {$phone} قبلاً در فهرست این رویداد ثبت شده است.";
            }
        }
        if ($errors !== []) {
            return back()->withErrors(['file' => $errors]);
        }
        try {
            DB::transaction(fn () => $event->guests()->insert($prepared));
        } catch (QueryException $exception) {
            if (! in_array($exception->getCode(), ['23000', '23505'], true)) {
                throw $exception;
            }

            $conflictingPhones = $event->guests()->whereIn('phone', array_keys($batchPhones))->pluck('phone')->all();
            $errors = collect($conflictingPhones)->map(fn ($phone) => "ردیف {$batchPhones[$phone]}: شماره {$phone} هم‌زمان در فهرست این رویداد ثبت شده است.")->all();

            return back()->withErrors(['file' => $errors ?: ['اطلاعات فایل با یک ثبت هم‌زمان تداخل دارد؛ لطفاً فایل را دوباره بررسی کنید.']]);
        }

        return redirect()->route('admin.guests.index', $event)->with('success', count($prepared).' مهمان با موفقیت وارد شد.');
    }

    public function report(Event $event): View
    {
        $total = $event->guests()->count();
        $present = $event->guests()->has('attendance')->count();

        return view('admin.events.report', ['event' => $event, 'total' => $total, 'present' => $present, 'absent' => $total - $present, 'percentage' => $total ? round($present * 100 / $total, 1) : 0]);
    }

    public function export(Event $event): mixed
    {
        return Excel::download(new EventReportExport($event), 'event-'.$event->id.'-report.xlsx');
    }
}
