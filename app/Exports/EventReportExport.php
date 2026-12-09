<?php

namespace App\Exports;

use App\Models\Event;
use App\Models\Guest;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class EventReportExport implements FromQuery, WithHeadings, WithMapping
{
    public function __construct(public Event $event) {}

    public function headings(): array
    {
        return ['first_name', 'last_name', 'gender', 'phone', 'job', 'attendance_status', 'checked_in_at', 'operator_name'];
    }

    public function query(): HasMany
    {
        return $this->event->guests()->with('attendance.operator')->orderBy('guests.id');
    }

    /**
     * @param  Guest  $guest
     */
    public function map(mixed $guest): array
    {
        return [
            $guest->first_name,
            $guest->last_name,
            $guest->gender,
            $guest->phone,
            $guest->job,
            $guest->attendance ? 'حاضر' : 'غایب',
            $guest->attendance?->checked_in_at?->format('Y-m-d H:i:s'),
            $guest->attendance?->operator?->first_name.' '.$guest->attendance?->operator?->last_name,
        ];
    }
}
