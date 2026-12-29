<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class HrSystemSetting extends Model
{
    protected $fillable = [
        'working_days',
        'late_grace_minutes',
        'overtime_weekday_multiplier',
        'overtime_holiday_multiplier',
        'strict_geofence',
        'payroll_pay_day',
        'usd_to_khr_rate',
        'default_tax_rate_percent',
        'default_nssf_rate_percent',
        'bank_transfer_format',
    ];

    protected $casts = [
        'working_days' => 'array',
        'strict_geofence' => 'boolean',
        'overtime_weekday_multiplier' => 'float',
        'overtime_holiday_multiplier' => 'float',
        'usd_to_khr_rate' => 'float',
        'default_tax_rate_percent' => 'float',
        'default_nssf_rate_percent' => 'float',
    ];

    public static function current(): self
    {
        $row = self::firstOrCreate([], [
            'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            'late_grace_minutes' => 15,
            'overtime_weekday_multiplier' => 1.50,
            'overtime_holiday_multiplier' => 2.00,
            'strict_geofence' => false,
            'payroll_pay_day' => 25,
            'usd_to_khr_rate' => 4100.00,
            'default_tax_rate_percent' => 10.00,
            'default_nssf_rate_percent' => 2.00,
            'bank_transfer_format' => 'aba',
        ]);

        if (empty($row->working_days)) {
            $row->working_days = ['mon', 'tue', 'wed', 'thu', 'fri'];
        }

        return $row;
    }

    public function isWorkingDay(Carbon $date): bool
    {
        $days = $this->working_days ?: ['mon', 'tue', 'wed', 'thu', 'fri'];

        return in_array(strtolower($date->format('D')), $days, true);
    }
}
