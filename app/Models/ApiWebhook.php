<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiWebhook extends Model
{
    protected $fillable = ['name', 'target_url', 'events', 'secret', 'is_active'];
    protected $hidden = ['secret'];
    protected $casts = ['events' => 'array', 'is_active' => 'boolean'];
}
