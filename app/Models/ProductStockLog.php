<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductStockLog extends Model
{
    public const TYPE_INCREMENT = 'increment';

    public const TYPE_DECREMENT = 'decrement';

    public const TYPE_SET = 'set';

    public const TYPE_SALE = 'sale';

    public $timestamps = false;

    protected $table = 'product_stock_logs';

    protected $fillable = [
        'product_id',
        'actor_id',
        'type',
        'delta',
        'before_qty',
        'after_qty',
        'reason',
        'reference_id',
        'created_at',
    ];

    protected $casts = [
        'delta' => 'integer',
        'before_qty' => 'integer',
        'after_qty' => 'integer',
        'created_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(DigitalProduct::class, 'product_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
