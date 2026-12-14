<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentTemplate extends Model
{
    protected $fillable = ['code', 'title_en', 'title_km', 'category', 'body_en', 'body_km', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
