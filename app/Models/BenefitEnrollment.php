<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BenefitEnrollment extends Model
{
    protected $fillable = ['benefit_plan_id', 'employee_id', 'enrolled_at', 'status'];

    protected $casts = ['enrolled_at' => 'date'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BenefitPlan::class, 'benefit_plan_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
