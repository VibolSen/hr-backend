<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseEnrollment extends Model
{
    protected $fillable = ['course_id', 'employee_id', 'status', 'progress_percent', 'completed_at'];
    protected $casts = ['completed_at' => 'datetime'];

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
