<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetReturn extends Model
{
    protected $fillable = ['offboarding_case_id', 'asset_name', 'asset_tag', 'condition', 'returned', 'returned_at'];

    protected $casts = ['returned' => 'boolean', 'returned_at' => 'datetime'];

    public function offboardingCase(): BelongsTo
    {
        return $this->belongsTo(OffboardingCase::class);
    }
}
