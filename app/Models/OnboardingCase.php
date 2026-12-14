<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OnboardingCase extends Model
{
    protected $fillable = ['employee_id', 'template_id', 'start_date', 'target_completion_date', 'status', 'welcome_message_en', 'welcome_message_km'];

    protected $casts = ['start_date' => 'date', 'target_completion_date' => 'date'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(OnboardingTask::class);
    }

    public function provisioningRequests(): HasMany
    {
        return $this->hasMany(ProvisioningRequest::class);
    }
}
