<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'year',
        'entitled_days',
        'carried_forward_days',
        'accrued_days',
        'used_days',
        'pending_days',
    ];

    protected $appends = ['available_days'];

    protected $casts = [
        'entitled_days' => 'decimal:2',
        'carried_forward_days' => 'decimal:2',
        'accrued_days' => 'decimal:2',
        'used_days' => 'decimal:2',
        'pending_days' => 'decimal:2',
    ];

    public function getAvailableDaysAttribute(): float
    {
        return round(
            (float) $this->entitled_days + (float) $this->carried_forward_days - (float) $this->used_days - (float) $this->pending_days,
            2
        );
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
