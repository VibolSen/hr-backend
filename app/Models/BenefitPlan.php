<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BenefitPlan extends Model
{
    protected $fillable = ['code', 'name_en', 'name_km', 'category', 'provider', 'employer_contribution', 'employee_contribution', 'currency', 'is_active'];

    protected $casts = [
        'employer_contribution' => 'decimal:2',
        'employee_contribution' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function enrollments(): HasMany
    {
        return $this->hasMany(BenefitEnrollment::class);
    }
}
