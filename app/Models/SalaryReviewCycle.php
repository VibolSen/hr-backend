<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryReviewCycle extends Model
{
    protected $fillable = ['name_en', 'name_km', 'year', 'budget_percent', 'status'];

    protected $casts = ['budget_percent' => 'decimal:2'];

    public function proposals(): HasMany
    {
        return $this->hasMany(MeritProposal::class);
    }
}
