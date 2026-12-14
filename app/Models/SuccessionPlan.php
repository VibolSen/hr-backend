<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuccessionPlan extends Model
{
    protected $fillable = ['critical_role', 'incumbent_employee_id', 'successor_employee_id', 'readiness', 'development_notes'];

    public function incumbent(): BelongsTo { return $this->belongsTo(Employee::class, 'incumbent_employee_id'); }
    public function successor(): BelongsTo { return $this->belongsTo(Employee::class, 'successor_employee_id'); }
}
