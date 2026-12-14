<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplianceReminder extends Model
{
    protected $fillable = ['title_en', 'title_km', 'jurisdiction', 'due_date', 'status', 'notes'];
    protected $casts = ['due_date' => 'date'];
}
