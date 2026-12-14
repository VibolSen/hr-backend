<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SsoProvider extends Model
{
    protected $fillable = [
        'name',
        'driver',
        'client_id',
        'client_secret',
        'discovery_url',
        'redirect_uri',
        'enabled',
        'settings',
    ];

    protected $hidden = ['client_secret'];

    protected $casts = [
        'enabled' => 'boolean',
        'settings' => 'array',
    ];
}
