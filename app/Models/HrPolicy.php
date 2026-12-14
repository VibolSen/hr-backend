<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrPolicy extends Model
{
    protected $fillable = [
        'title_en',
        'title_km',
        'category',
        'version',
        'content_en',
        'content_km',
        'file_path',
        'requires_acknowledgment',
        'is_active',
    ];

    protected $casts = [
        'requires_acknowledgment' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function acknowledgments(): HasMany
    {
        return $this->hasMany(PolicyAcknowledgment::class);
    }
}
