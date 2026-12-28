<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutStatusLog extends Model
{
    public $timestamps = false;

    protected $table = 'payout_status_logs';

    protected $fillable = [
        'payout_id',
        'from_status',
        'to_status',
        'actor_id',
        'actor_role',
        'note',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function payout(): BelongsTo
    {
        return $this->belongsTo(PayoutTransaction::class, 'payout_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

