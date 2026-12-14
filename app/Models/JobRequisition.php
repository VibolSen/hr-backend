<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobRequisition extends Model
{
    protected $fillable = ['req_code', 'title', 'department_id', 'location_id', 'headcount', 'employment_type', 'budget_salary_min', 'budget_salary_max', 'justification', 'status', 'requested_by', 'approved_by'];

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function location(): BelongsTo { return $this->belongsTo(Location::class); }
}
