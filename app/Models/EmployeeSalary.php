<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalary extends Model
{
    protected $fillable = ['employee_id', 'salary_structure_id', 'base_salary', 'monthly_allowances', 'monthly_deductions', 'currency', 'bank_name', 'bank_account', 'effective_date'];

    protected $casts = [
        'base_salary' => 'decimal:2',
        'monthly_allowances' => 'decimal:2',
        'monthly_deductions' => 'decimal:2',
        'effective_date' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(SalaryStructure::class, 'salary_structure_id');
    }
}
