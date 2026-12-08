<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['invitation_generation_run_id', 'guest_id', 'guest_uuid', 'status', 'file_path', 'error_message'])]
class GeneratedInvitation extends Model
{
    public function run(): BelongsTo
    {
        return $this->belongsTo(InvitationGenerationRun::class, 'invitation_generation_run_id');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }
}
