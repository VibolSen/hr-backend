<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidate extends Model
{
    protected $fillable = ['full_name', 'email', 'phone', 'source', 'tags', 'resume_path', 'parsed_resume_text', 'acquisition_cost'];

    protected $casts = ['tags' => 'array', 'acquisition_cost' => 'decimal:2'];

    public function applications(): HasMany { return $this->hasMany(Application::class); }
}
