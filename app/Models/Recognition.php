<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recognition extends Model
{
    protected $fillable = ['from_user_id', 'to_employee_id', 'badge', 'points', 'message'];

    public function fromUser(): BelongsTo { return $this->belongsTo(User::class, 'from_user_id'); }
    public function toEmployee(): BelongsTo { return $this->belongsTo(Employee::class, 'to_employee_id'); }
}
