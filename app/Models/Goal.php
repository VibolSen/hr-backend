<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Goal extends Model
{
    protected $fillable = ['employee_id', 'framework', 'title_en', 'title_km', 'key_results', 'progress_percent', 'due_date', 'status'];

    protected $casts = ['due_date' => 'date'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
