<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerformanceReview extends Model
{
    protected $fillable = ['review_cycle_id', 'employee_id', 'reviewer_id', 'review_type', 'performance_score', 'potential_score', 'nine_box_label', 'summary', 'status'];
    protected $casts = ['performance_score' => 'decimal:2', 'potential_score' => 'decimal:2'];

    public function cycle(): BelongsTo { return $this->belongsTo(ReviewCycle::class, 'review_cycle_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewer_id'); }
}
