<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrDocument extends Model
{
    protected $fillable = [
        'title_en', 'title_km', 'category', 'employee_id', 'access_level',
        'current_version', 'file_path', 'expiry_date', 'requires_signature', 'created_by',
    ];

    protected $casts = ['expiry_date' => 'date', 'requires_signature' => 'boolean'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    public function signatureRequests(): HasMany
    {
        return $this->hasMany(SignatureRequest::class);
    }
}
