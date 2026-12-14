<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    protected $fillable = ['job_posting_id', 'candidate_id', 'stage', 'rating', 'notes', 'hired_at'];

    protected $casts = ['hired_at' => 'datetime'];

    public function jobPosting(): BelongsTo { return $this->belongsTo(JobPosting::class); }
    public function candidate(): BelongsTo { return $this->belongsTo(Candidate::class); }
    public function interviews(): HasMany { return $this->hasMany(Interview::class); }
    public function offerLetters(): HasMany { return $this->hasMany(OfferLetter::class); }
}
