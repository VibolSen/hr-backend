<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferLetter extends Model
{
    protected $fillable = ['application_id', 'offered_salary', 'currency', 'start_date', 'terms', 'status', 'signed_at'];

    protected $casts = ['offered_salary' => 'decimal:2', 'start_date' => 'date', 'signed_at' => 'datetime'];

    public function application(): BelongsTo { return $this->belongsTo(Application::class); }
}
