<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['event_id', 'template_path', 'template_mime_type', 'template_width', 'template_height', 'template_hash', 'configuration'])]
class EventInvitationDesign extends Model
{
    protected function casts(): array
    {
        return ['configuration' => 'array'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function generationRuns(): HasMany
    {
        return $this->hasMany(InvitationGenerationRun::class);
    }
}
