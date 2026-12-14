<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnboardingTask extends Model
{
    protected $fillable = ['onboarding_case_id', 'title_en', 'title_km', 'assigned_role', 'category', 'due_date', 'status', 'completed_at', 'completed_by'];

    protected $casts = ['due_date' => 'date', 'completed_at' => 'datetime'];

    public function onboardingCase(): BelongsTo
    {
        return $this->belongsTo(OnboardingCase::class);
    }
}
