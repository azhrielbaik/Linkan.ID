<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PayoutTransaction extends Model
{
    use HasFactory;

    protected $table = 'payout_transactions';

    protected $fillable = [
        'payout_code',
        'user_id',
        'amount',
        'gross_amount',
        'commission',
        'commission_percent',
        'method',
        'account_name',
        'account_number',
        'bank_name',
        'status',
        'reference_number',
        'transfer_proof',
        'rejection_reason',
        'admin_notes',
        'processed_at',
        'processed_by',
        'processing_at',
        'completed_at',
        'cancelled_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'commission' => 'decimal:2',
        'commission_percent' => 'decimal:2',
        'processed_at' => 'datetime',
        'processing_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function processor()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PayoutStatusLog::class, 'payout_id')->orderBy('created_at')->orderBy('id');
    }

    public static function generatePayoutCode(): string
    {
        $prefix = 'PAY-'.now()->format('Ymd').'-';

        do {
            $code = $prefix.strtoupper(Str::random(4));
        } while (static::where('payout_code', $code)->exists());

        return $code;
    }

    public function recordStatusLog(?string $fromStatus, string $toStatus, ?User $actor = null, ?string $note = null): PayoutStatusLog
    {
        return PayoutStatusLog::create([
            'payout_id' => $this->id,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $actor?->id,
            'actor_role' => $actor?->role,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu Verifikasi',
            'processing' => 'Sedang Diproses',
            'on_hold', 'hold' => 'Ditahan Sementara',
            'completed', 'approved', 'success' => 'Selesai',
            'rejected', 'failed' => 'Ditolak',
            'cancelled' => 'Dibatalkan',
            default => ucfirst((string) $this->status),
        };
    }

    protected static function boot()
    {
        parent::boot();

        static::created(function ($model) {
            broadcast(new \App\Events\PlatformNotificationEvent);
            if ($model->user_id) {
                broadcast(new \App\Events\SellerNotificationEvent((int) $model->user_id));
            }
        });

        static::updated(function ($model) {
            if ($model->isDirty('status')) {
                broadcast(new \App\Events\PlatformNotificationEvent);
                if ($model->user_id) {
                    broadcast(new \App\Events\SellerNotificationEvent((int) $model->user_id));
                }
            }
        });
    }
}
