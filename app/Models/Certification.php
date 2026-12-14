<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certification extends Model
{
    protected $fillable = ['employee_id', 'name', 'issuing_org', 'issued_date', 'expiry_date'];
    protected $casts = ['issued_date' => 'date', 'expiry_date' => 'date'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
