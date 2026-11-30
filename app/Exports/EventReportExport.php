<?php

namespace App\Exports;

use App\Models\Event;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class EventReportExport implements FromCollection, WithHeadings
{
    public function __construct(public Event $event) {}

    public function headings(): array
    {
        return ['first_name', 'last_name', 'phone', 'job', 'attendance_status', 'checked_in_at', 'operator_name'];
    }

    public function collection(): Collection
    {
        return $this->event->guests()->with('attendance.operator')->orderBy('id')->get()->map(fn ($guest) => [$guest->first_name, $guest->last_name, $guest->phone, $guest->job, $guest->attendance ? 'حاضر' : 'غایب', $guest->attendance?->checked_in_at?->format('Y-m-d H:i:s'), $guest->attendance?->operator?->first_name.' '.$guest->attendance?->operator?->last_name]);
    }
}
