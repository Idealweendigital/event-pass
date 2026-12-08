<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['name', 'description', 'event_date', 'status'])]
class Event extends Model
{
    protected function casts(): array
    {
        return ['event_date' => 'date'];
    }

    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    public function invitationDesign(): HasOne
    {
        return $this->hasOne(EventInvitationDesign::class);
    }

    public function invitationGenerationRuns(): HasMany
    {
        return $this->hasMany(InvitationGenerationRun::class);
    }
}
