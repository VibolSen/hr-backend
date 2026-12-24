<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'name_en',
        'name_km',
        'logo_path',
        'tax_id',
        'nssf_number',
        'address',
        'working_days_json',
        'work_start_time',
        'work_end_time',
        'fiscal_year_start_month',
    ];

    protected $casts = [
        'working_days_json' => 'array',
    ];
}
