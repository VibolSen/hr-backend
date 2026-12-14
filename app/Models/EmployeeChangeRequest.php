<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeChangeRequest extends Model
{
    protected $fillable = ['employee_id', 'initiated_by', 'change_type', 'proposed_changes', 'effective_date', 'justification', 'status', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['proposed_changes' => 'array', 'effective_date' => 'date', 'reviewed_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
