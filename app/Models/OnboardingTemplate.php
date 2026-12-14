<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OnboardingTemplate extends Model
{
    protected $fillable = ['name_en', 'name_km', 'department_code', 'default_tasks', 'is_active'];

    protected $casts = ['default_tasks' => 'array', 'is_active' => 'boolean'];
}
