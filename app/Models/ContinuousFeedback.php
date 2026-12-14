<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContinuousFeedback extends Model
{
    protected $table = 'continuous_feedback';
    protected $fillable = ['from_user_id', 'to_employee_id', 'type', 'message', 'is_public'];
    protected $casts = ['is_public' => 'boolean'];

    public function fromUser(): BelongsTo { return $this->belongsTo(User::class, 'from_user_id'); }
    public function toEmployee(): BelongsTo { return $this->belongsTo(Employee::class, 'to_employee_id'); }
}
