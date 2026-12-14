<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningBudget extends Model
{
    protected $fillable = ['department_id', 'year', 'allocated_amount', 'spent_amount'];
    protected $casts = ['allocated_amount' => 'decimal:2', 'spent_amount' => 'decimal:2'];

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
}
