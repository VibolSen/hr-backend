<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecruitmentReferral extends Model
{
    protected $fillable = [
        'job_posting_id',
        'candidate_id',
        'referrer_employee_id',
        'agency_name',
        'referral_type',
        'status',
        'bonus_amount',
        'bonus_paid_at',
    ];

    protected $casts = [
        'bonus_amount' => 'decimal:2',
        'bonus_paid_at' => 'datetime',
    ];

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'referrer_employee_id');
    }
}
