<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeavePolicy extends Model
{
    protected $fillable = [
        'name',
        'leave_type_id',
        'location_id',
        'employment_type',
        'min_tenure_months',
        'annual_entitlement',
        'accrual_frequency',
        'carry_forward_limit',
        'is_active',
    ];

    protected $casts = [
        'annual_entitlement' => 'decimal:2',
        'carry_forward_limit' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
