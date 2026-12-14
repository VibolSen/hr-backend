<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $fillable = ['code', 'title_en', 'title_km', 'provider', 'delivery_type', 'duration_hours', 'cost', 'is_active'];
    protected $casts = ['cost' => 'decimal:2', 'is_active' => 'boolean'];

    public function enrollments(): HasMany { return $this->hasMany(CourseEnrollment::class); }
}
