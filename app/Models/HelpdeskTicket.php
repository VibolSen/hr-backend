<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HelpdeskTicket extends Model
{
    protected $fillable = [
        'ticket_number',
        'employee_id',
        'category',
        'priority',
        'subject',
        'description',
        'status',
        'assigned_to',
        'resolved_at',
    ];

    protected $casts = ['resolved_at' => 'datetime'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(HelpdeskComment::class);
    }
}
