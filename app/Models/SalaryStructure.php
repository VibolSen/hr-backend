<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalaryStructure extends Model
{
    protected $fillable = ['code', 'name_en', 'name_km', 'currency', 'base_salary', 'allowances', 'deductions', 'tax_rate_percent', 'nssf_rate_percent', 'is_active'];

    protected $casts = [
        'base_salary' => 'decimal:2',
        'allowances' => 'array',
        'deductions' => 'array',
        'tax_rate_percent' => 'decimal:2',
        'nssf_rate_percent' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
