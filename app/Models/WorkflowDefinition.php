<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowDefinition extends Model
{
    protected $fillable = ['name_en', 'name_km', 'module', 'steps', 'is_active'];
    protected $casts = ['steps' => 'array', 'is_active' => 'boolean'];
}
