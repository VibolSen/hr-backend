<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IndividualDevelopmentPlan extends Model
{
    protected $fillable = ['employee_id', 'title', 'target_skills', 'target_date', 'status'];
    protected $casts = ['target_date' => 'date'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
