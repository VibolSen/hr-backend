<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Timesheet extends Model
{
    protected $fillable = ['employee_id', 'week_start', 'week_end', 'total_hours', 'status', 'reviewed_by', 'submitted_at', 'reviewed_at', 'notes'];

    protected $casts = ['week_start' => 'date', 'week_end' => 'date', 'total_hours' => 'decimal:2', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimesheetEntry::class);
    }
}
