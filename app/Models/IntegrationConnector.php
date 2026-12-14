<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationConnector extends Model
{
    protected $fillable = ['provider', 'display_name', 'category', 'enabled', 'config', 'last_synced_at'];
    protected $casts = ['enabled' => 'boolean', 'config' => 'array', 'last_synced_at' => 'datetime'];
}
