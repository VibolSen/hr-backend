<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobPosting extends Model
{
    protected $fillable = ['job_requisition_id', 'slug', 'title_en', 'title_km', 'description_en', 'description_km', 'location_name', 'employment_type', 'status', 'published_at'];

    protected $casts = ['published_at' => 'datetime'];

    public function applications(): HasMany { return $this->hasMany(Application::class); }
}
