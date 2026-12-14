<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    protected $fillable = ['application_id', 'interviewer_id', 'scheduled_at', 'mode', 'meeting_link', 'score', 'feedback', 'recommendation', 'status'];

    protected $casts = ['scheduled_at' => 'datetime'];

    public function application(): BelongsTo { return $this->belongsTo(Application::class); }
    public function interviewer(): BelongsTo { return $this->belongsTo(User::class, 'interviewer_id'); }
}
