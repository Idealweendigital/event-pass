<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['event_id', 'event_invitation_design_id', 'template_path', 'template_width', 'template_height', 'configuration', 'batch_id', 'status', 'total_guests', 'completed_guests', 'failed_guests', 'zip_path', 'error_message', 'finalization_started_at'])]
class InvitationGenerationRun extends Model
{
    public const ACTIVE_STATUSES = ['pending', 'running', 'finalizing'];

    protected function casts(): array
    {
        return [
            'template_width' => 'integer',
            'template_height' => 'integer',
            'configuration' => 'array',
            'total_guests' => 'integer',
            'completed_guests' => 'integer',
            'failed_guests' => 'integer',
            'finalization_started_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function design(): BelongsTo
    {
        return $this->belongsTo(EventInvitationDesign::class, 'event_invitation_design_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(GeneratedInvitation::class);
    }
}
