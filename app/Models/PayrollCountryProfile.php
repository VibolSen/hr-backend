<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollCountryProfile extends Model
{
    protected $fillable = [
        'code',
        'name_en',
        'name_km',
        'currency',
        'tax_slabs_json',
        'statutory_rules_json',
        'is_default',
    ];

    protected $casts = [
        'tax_slabs_json' => 'array',
        'statutory_rules_json' => 'array',
        'is_default' => 'boolean',
    ];
}
