<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PolicyAcknowledgment extends Model
{
    public $timestamps = false;

    protected $fillable = ['hr_policy_id', 'employee_id', 'acknowledged_at'];

    protected $casts = ['acknowledged_at' => 'datetime'];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(HrPolicy::class, 'hr_policy_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
