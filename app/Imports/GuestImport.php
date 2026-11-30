<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class GuestImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows): void {}
}
