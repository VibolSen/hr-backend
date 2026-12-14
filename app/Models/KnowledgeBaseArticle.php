<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeBaseArticle extends Model
{
    protected $fillable = [
        'slug',
        'category',
        'title_en',
        'title_km',
        'content_en',
        'content_km',
        'is_published',
        'views_count',
    ];

    protected $casts = ['is_published' => 'boolean'];
}
