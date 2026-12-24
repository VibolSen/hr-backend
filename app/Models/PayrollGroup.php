<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollGroup extends Model
{
    protected $fillable = [
        'code',
        'name',
        'country_profile_id',
        'pay_frequency',
        'pay_day',
    ];

    public function countryProfile(): BelongsTo
    {
        return $this->belongsTo(PayrollCountryProfile::class, 'country_profile_id');
    }
}
