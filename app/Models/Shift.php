<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    protected $fillable = ['code', 'name_en', 'name_km', 'start_time', 'end_time', 'break_minutes', 'grace_minutes', 'is_overnight', 'is_active'];

    protected $casts = ['is_overnight' => 'boolean', 'is_active' => 'boolean'];
}
