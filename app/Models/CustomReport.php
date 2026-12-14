<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomReport extends Model
{
    protected $fillable = ['name', 'dataset', 'fields', 'filters', 'schedule_cron', 'recipient_email', 'created_by'];
    protected $casts = ['fields' => 'array', 'filters' => 'array'];
}
