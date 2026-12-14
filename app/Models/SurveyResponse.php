<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveyResponse extends Model
{
    protected $fillable = ['survey_id', 'respondent_hash', 'overall_score', 'answers', 'comment', 'sentiment'];
    protected $casts = ['answers' => 'array'];

    public function survey(): BelongsTo { return $this->belongsTo(Survey::class); }
}
