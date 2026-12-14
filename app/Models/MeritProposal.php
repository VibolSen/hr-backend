<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeritProposal extends Model
{
    protected $fillable = ['salary_review_cycle_id', 'employee_id', 'current_salary', 'proposed_salary', 'increase_percent', 'justification', 'status', 'proposed_by', 'reviewed_by'];

    protected $casts = [
        'current_salary' => 'decimal:2',
        'proposed_salary' => 'decimal:2',
        'increase_percent' => 'decimal:2',
    ];

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(SalaryReviewCycle::class, 'salary_review_cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
