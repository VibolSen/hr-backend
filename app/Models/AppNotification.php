<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppNotification extends Model
{
    protected $fillable = ['user_id', 'channel', 'title_en', 'title_km', 'body_en', 'body_km', 'action_url', 'read_at'];
    protected $casts = ['read_at' => 'datetime'];
}
