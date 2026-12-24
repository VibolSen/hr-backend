<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PreboardingCase extends Model
{
    protected $fillable = [
        'candidate_id',
        'application_id',
        'expected_start_date',
        'background_check_status',
        'welcome_kit_status',
        'documents_completed',
        'status',
        'notes',
    ];

    protected $casts = [
        'expected_start_date' => 'date',
        'documents_completed' => 'boolean',
    ];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(PreboardingMilestone::class);
    }
}
