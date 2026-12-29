<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeContract extends Model
{
    protected $fillable = [
        'employee_id',
        'contract_number',
        'contract_type',
        'start_date',
        'end_date',
        'probation_end_date',
        'base_salary',
        'currency',
        'status',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'probation_end_date' => 'date',
        'base_salary' => 'decimal:2',
    ];

    protected $appends = ['days_until_expiry', 'is_expiring_soon'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function getDaysUntilExpiryAttribute(): ?int
    {
        if (! $this->end_date || $this->status !== 'active') {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->end_date->startOfDay(), false);
    }

    public function getIsExpiringSoonAttribute(): bool
    {
        $days = $this->days_until_expiry;

        return $days !== null && $days >= 0 && $days <= 45;
    }
}
