<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Survey extends Model
{
    protected $fillable = ['title_en', 'title_km', 'type', 'is_anonymous', 'questions', 'status'];
    protected $casts = ['is_anonymous' => 'boolean', 'questions' => 'array'];

    public function responses(): HasMany { return $this->hasMany(SurveyResponse::class); }
    public function actionPlans(): HasMany { return $this->hasMany(SurveyActionPlan::class); }
}
