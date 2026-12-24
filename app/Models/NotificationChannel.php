<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationChannel extends Model
{
    protected $fillable = ['channel', 'enabled', 'config_json'];

    protected $casts = [
        'enabled' => 'boolean',
        'config_json' => 'array',
    ];
}
