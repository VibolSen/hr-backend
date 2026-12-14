<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DataRetentionPolicy extends Model
{
    protected $fillable = ['entity_type', 'retention_days', 'auto_anonymize', 'last_executed_at'];
    protected $casts = ['auto_anonymize' => 'boolean', 'last_executed_at' => 'datetime'];
}
