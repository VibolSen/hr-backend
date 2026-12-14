<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeoFence extends Model
{
    protected $fillable = ['name', 'location_id', 'latitude', 'longitude', 'radius_meters', 'is_active'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
