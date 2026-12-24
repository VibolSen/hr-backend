<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDependent extends Model
{
    protected $fillable = [
        'employee_id',
        'full_name',
        'relationship',
        'date_of_birth',
        'national_id',
        'phone',
        'is_tax_dependent',
        'is_insurance_beneficiary',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'is_tax_dependent' => 'boolean',
        'is_insurance_beneficiary' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
