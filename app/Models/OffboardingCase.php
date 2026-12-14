<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OffboardingCase extends Model
{
    protected $fillable = [
        'employee_id', 'last_working_day', 'reason', 'status',
        'access_revoked', 'access_revoked_at', 'exit_interview_notes',
        'exit_satisfaction_score', 'final_settlement_amount', 'settlement_status',
    ];

    protected $casts = [
        'last_working_day' => 'date',
        'access_revoked' => 'boolean',
        'access_revoked_at' => 'datetime',
        'final_settlement_amount' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assetReturns(): HasMany
    {
        return $this->hasMany(AssetReturn::class);
    }
}
