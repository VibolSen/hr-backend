<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveyActionPlan extends Model
{
    protected $fillable = ['survey_id', 'title', 'owner_name', 'due_date', 'status'];
    protected $casts = ['due_date' => 'date'];

    public function survey(): BelongsTo { return $this->belongsTo(Survey::class); }
}
