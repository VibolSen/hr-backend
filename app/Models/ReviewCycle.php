<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReviewCycle extends Model
{
    protected $fillable = ['name_en', 'name_km', 'frequency', 'start_date', 'end_date', 'status'];
    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    public function reviews(): HasMany { return $this->hasMany(PerformanceReview::class); }
}
