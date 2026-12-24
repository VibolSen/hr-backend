<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreboardingMilestone extends Model
{
    protected $fillable = [
        'preboarding_case_id',
        'title_en',
        'title_km',
        'due_days_before_start',
        'is_completed',
        'completed_at',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'completed_at' => 'datetime',
    ];

    public function preboardingCase(): BelongsTo
    {
        return $this->belongsTo(PreboardingCase::class);
    }
}
