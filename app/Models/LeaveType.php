<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeaveType extends Model
{
    protected $fillable = [
        'code',
        'name_en',
        'name_km',
        'is_paid',
        'requires_attachment',
        'default_days_per_year',
        'max_carry_forward',
        'color',
        'is_active',
    ];

    protected $casts = [
        'is_paid' => 'boolean',
        'requires_attachment' => 'boolean',
        'default_days_per_year' => 'decimal:2',
        'max_carry_forward' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function policies(): HasMany
    {
        return $this->hasMany(LeavePolicy::class);
    }
}
