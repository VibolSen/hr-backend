<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TalentPoolEntry extends Model
{
    protected $fillable = [
        'candidate_id',
        'skills_tags',
        'availability_status',
        'notes',
        'added_by',
    ];

    protected $casts = [
        'skills_tags' => 'array',
    ];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
