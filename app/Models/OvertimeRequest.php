<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeRequest extends Model
{
    protected $fillable = ['employee_id', 'work_date', 'hours', 'rate_multiplier', 'reason', 'status', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['work_date' => 'date', 'hours' => 'decimal:2', 'rate_multiplier' => 'decimal:2', 'reviewed_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
