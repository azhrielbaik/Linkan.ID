<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    public const DISPLAY_TIMEZONE = 'Asia/Jakarta';

    protected $fillable = [
        'order_id', 'product_id', 'buyer_name', 'buyer_email', 'qty', 'total_price', 'status', 'payment_method',
    ];

    protected $casts = [
        'total_price' => 'decimal:2',
        'qty' => 'integer',
        'status' => \App\Enums\TransactionStatus::class,
    ];

    protected $with = ['product']; // Eager load product relationship

    public static function getValidStatuses(): array
    {
        return array_column(\App\Enums\TransactionStatus::cases(), 'value');
    }

    public function getStatusValueAttribute(): string
    {
        return $this->status instanceof \BackedEnum ? $this->status->value : (string) ($this->attributes['status'] ?? 'pending');
    }

    public function getStatusLabelAttribute(): string
    {
        $status = strtolower($this->status_value);

        return match ($status) {
            'success', 'completed', 'complete' => __('admin.status_completed'),
            'failed', 'cancelled', 'cancel' => __('admin.status_cancelled'),
            'disputed' => __('admin.status_disputed'),
            'refunded' => __('admin.status_refunded'),
            default => __('admin.status_pending'),
        };
    }

    public function getStatusClassAttribute(): string
    {
        $status = strtolower($this->status_value);

        return match ($status) {
            'success', 'completed', 'complete' => 'status-success',
            'failed', 'cancelled', 'cancel' => 'status-failed',
            'disputed' => 'status-disputed',
            'refunded' => 'status-refunded',
            default => 'status-pending',
        };
    }

    public function formatCreatedAt(string $format = 'd M Y, H:i', string $fallback = '-', bool $withTimezoneLabel = false): string
    {
        if (! $this->created_at) {
            return $fallback;
        }

        $formatted = $this->created_at
            ->copy()
            ->timezone(self::DISPLAY_TIMEZONE)
            ->translatedFormat($format);

        return $withTimezoneLabel ? "{$formatted} WIB" : $formatted;
    }

    public function getFormattedCreatedAtAttribute(): string
    {
        return $this->formatCreatedAt('d M Y, H:i', '-', true);
    }

    public function getFormattedCreatedDateAttribute(): string
    {
        return $this->formatCreatedAt('d M Y', '-');
    }

    public function getFormattedPaymentMethodAttribute(): string
    {
        $paymentMethod = $this->payment_method ?: '-';
        if ($paymentMethod === '-') {
            return '-';
        }

        $parts = explode('-', $paymentMethod);
        $mainType = ucwords(str_replace('_', ' ', $parts[0]));
        if (strtolower($mainType) === 'qris') {
            $mainType = 'QRIS';
        }
        if (strtolower($mainType) === 'gopay') {
            $mainType = 'GoPay';
        }
        if (strtolower($mainType) === 'shopeepay') {
            $mainType = 'ShopeePay';
        }

        if (count($parts) > 1) {
            $subType = strtoupper($parts[1]);

            return "{$mainType} ({$subType})";
        }

        return $mainType;
    }

    public function product()
    {
        return $this->belongsTo(DigitalProduct::class, 'product_id');
    }

    public function activeDispute(): HasOne
    {
        return $this->hasOne(Dispute::class, 'transaction_id')
            ->whereIn('status', ['pending', 'under_review']);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'buyer_email', 'email');
    }

    protected static function boot()
    {
        parent::boot();

        static::updated(function ($model) {
            if ($model->isDirty('status')) {
                if ($model->product && $model->product->user_id) {
                    broadcast(new \App\Events\SellerNotificationEvent($model->product->user_id));
                }
            }
        });
    }
}
