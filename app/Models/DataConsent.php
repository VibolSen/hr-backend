<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataConsent extends Model
{
    protected $fillable = ['user_id', 'purpose', 'granted', 'consented_at'];
    protected $casts = ['granted' => 'boolean', 'consented_at' => 'datetime'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
