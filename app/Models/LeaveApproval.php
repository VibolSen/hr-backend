<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveApproval extends Model
{
    public $timestamps = false;

    protected $fillable = ['leave_request_id', 'approver_id', 'stage', 'decision', 'comment', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime'];

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
