<?php

namespace App\Services;

use App\Enums\MidtransStatus;
use App\Enums\TransactionStatus;
use App\Events\SellerNotificationEvent;
use App\Jobs\SendDigitalProductEmailJob;
use App\Mail\SendDigitalProductMail;
use App\Models\DigitalProduct;
use App\Models\ProductStockLog;
use App\Models\Transaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Midtrans\Config;
use Midtrans\Snap;

class CheckoutService
{
    private const CHECKOUT_ORIGIN_CACHE_PREFIX = 'checkout_origin:';

    private function resolveRequestOrigin(): ?string
    {
        if (app()->runningInConsole() || ! app()->bound('request')) {
            return null;
        }

        $request = request();
        if (! $request) {
            return null;
        }

        return SendDigitalProductMail::normalizeBaseUrl($request->getSchemeAndHttpHost());
    }

    /**
     * Generate Midtrans Snap Token for checkout
     */
    public function generateSnapToken(DigitalProduct $product, int $qty, $customPrice, string $buyerName, string $buyerEmail): array
    {
        $itemPrice = $product->price;
        if ($product->pricing_type === 'pwyw' && $customPrice && $customPrice >= $product->price_min) {
            $itemPrice = $customPrice;
        }

        $totalPrice = $itemPrice * $qty;
        $snapToken = null;
        $orderId = 'ORDER-'.uniqid();

        if ($totalPrice > 0) {
            Config::$serverKey = config('services.midtrans.server_key');
            Config::$isProduction = config('services.midtrans.is_production');
            Config::$isSanitized = true;
            Config::$is3ds = true;

            $params = [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => $totalPrice,
                ],
                'customer_details' => [
                    'first_name' => $buyerName ?: 'Guest',
                    'email' => $buyerEmail ?: 'guest@example.com',
                ],
                'item_details' => [[
                    'id' => $product->id,
                    'price' => $itemPrice,
                    'quantity' => $qty,
                    'name' => $product->title,
                ]],
            ];

            try {
                $snapToken = Snap::getSnapToken($params);
                Log::channel('payment')->info('payment_snap_token_created', [
                    'event' => 'payment_snap_token_created',
                    'order_id' => $orderId,
                    'product_id' => $product->id,
                    'total_price' => $totalPrice,
                    'buyer_email' => $buyerEmail,
                ]);
            } catch (\Exception $e) {
                Log::channel('payment')->error('Failed to generate Midtrans Snap Token', [
                    'event' => 'payment_snap_token_failed',
                    'order_id' => $orderId,
                    'product_id' => $product->id,
                    'buyer_email' => $buyerEmail,
                    'error_message' => $e->getMessage(),
                ]);
                throw $e;
            }
        }

        return [
            'snapToken' => $snapToken,
            'orderId' => $orderId,
            'totalPrice' => $totalPrice,
            'itemPrice' => $itemPrice,
        ];
    }

    public function stockUnavailableMessage(DigitalProduct $product): string
    {
        if ($product->isOutOfStock()) {
            return 'Stok produk sudah habis.';
        }

        return 'Stok produk tidak mencukupi. Sisa stok: '.max(0, (int) ($product->quantity ?? 0)).'.';
    }

    /**
     * Store transaction from frontend JS callback
     */
    public function storeTransaction(array $data): Transaction
    {
        return DB::transaction(function () use ($data) {
            Log::channel('payment')->info('Store transaction initiated', [
                'event' => 'payment_store_transaction_initiated',
                'order_id' => $data['order_id'],
                'initial_status' => $data['transaction_status'],
            ]);

            $existingTransaction = Transaction::where('order_id', $data['order_id'])
                ->lockForUpdate()
                ->first();

            // Ubah status dari Midtrans ke status yang kita gunakan
            // PERBAIKAN: Untuk mencegah race condition dengan webhook, storeTransaction
            // hanya menyimpan status 'pending' untuk transaksi berbayar.
            $status = ($data['total_price'] == 0)
                ? TransactionStatus::SUCCESS
                : TransactionStatus::PENDING;

            $alreadySucceeded = $existingTransaction && $existingTransaction->status === TransactionStatus::SUCCESS;

            if ($status === TransactionStatus::SUCCESS && ! $alreadySucceeded) {
                $lockedProduct = DigitalProduct::whereKey($data['product_id'])->lockForUpdate()->first();
                if ($lockedProduct && ! $lockedProduct->hasEnoughStock((int) $data['qty'])) {
                    throw new \DomainException($this->stockUnavailableMessage($lockedProduct));
                }
            }

            Log::channel('payment')->info('Store transaction status converted', [
                'event' => 'payment_transaction_status_converted',
                'order_id' => $data['order_id'],
                'converted_status' => $status->value,
            ]);

            $transaction = Transaction::updateOrCreate(
                ['order_id' => $data['order_id']],
                [
                    'status' => $status,
                    'product_id' => $data['product_id'],
                    'buyer_email' => $data['buyer_email'],
                    'buyer_name' => $data['buyer_name'],
                    'qty' => $data['qty'],
                    'total_price' => $data['total_price'],
                ]
            );

            Log::channel('payment')->info('Store transaction upserted successfully', [
                'event' => 'payment_transaction_upserted',
                'order_id' => $data['order_id'],
                'transaction_id' => $transaction->id,
            ]);

            $checkoutOrigin = $this->resolveRequestOrigin();
            if ($checkoutOrigin !== null) {
                Cache::put(self::CHECKOUT_ORIGIN_CACHE_PREFIX.$data['order_id'], $checkoutOrigin, now()->addDays(2));
            }

            // Hanya kurangi stok & kirim email jika transaksi otomatis sukses (misal: produk gratis)
            if ($status === TransactionStatus::SUCCESS && ! $alreadySucceeded) {
                $product = DigitalProduct::whereKey($data['product_id'])->lockForUpdate()->first();
                if ($product) {
                    $wasOutOfStock = $product->isOutOfStock();
                    $this->decrementStockAndLog($product, (int) $data['qty'], (string) $data['order_id']);
                    $this->notifyIfStockExhausted($product, $wasOutOfStock);
                    SendDigitalProductEmailJob::dispatch($product, $transaction, $checkoutOrigin)->afterCommit();
                }
            }

            return $transaction;
        });
    }

    protected function fetchMidtransStatus(string $orderId): object
    {
        return \Midtrans\Transaction::status($orderId);
    }

    private function decrementStockAndLog(DigitalProduct $product, int $qty, string $orderId): void
    {
        if (! $product->hasStockLimit() || $qty <= 0) {
            return;
        }

        $beforeQty = max(0, (int) ($product->quantity ?? 0));
        $product->decrementStock($qty);
        $afterQty = max(0, (int) ($product->quantity ?? 0));

        ProductStockLog::create([
            'product_id' => $product->id,
            'actor_id' => null,
            'type' => ProductStockLog::TYPE_SALE,
            'delta' => -($beforeQty - $afterQty),
            'before_qty' => $beforeQty,
            'after_qty' => $afterQty,
            'reason' => 'Pembelian selesai',
            'reference_id' => $orderId,
            'created_at' => now(),
        ]);
    }

    private function notifyIfStockExhausted(DigitalProduct $product, bool $wasOutOfStock): void
    {
        if ($wasOutOfStock || ! $product->isOutOfStock() || ! $product->user_id) {
            return;
        }

        // Hapus status "sudah dibaca" lama agar notifikasi stok habis muncul kembali sebagai unread
        DB::table('notification_reads')
            ->where('user_id', $product->user_id)
            ->where('notification_key', 'oos_'.$product->id)
            ->delete();

        DB::afterCommit(function () use ($product) {
            try {
                broadcast(new SellerNotificationEvent((int) $product->user_id));
            } catch (\Throwable $e) {
                Log::warning('Failed to broadcast out-of-stock seller notification', [
                    'product_id' => $product->id,
                    'seller_id' => $product->user_id,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * Handle Midtrans Webhook Callback
     */
    public function handleCallback(?array $payload = null)
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');

        // Cek status langsung menggunakan order_id dari payload untuk menghindari isu php://input
        try {
            $payloadArray = $payload ?? request()->all();
            if (empty($payloadArray['order_id'])) {
                return ['status' => 400, 'message' => 'Missing order_id in payload'];
            }

            $status_response = $this->fetchMidtransStatus($payloadArray['order_id']);
            $orderId = $status_response->order_id;
            $transactionStatusRaw = $status_response->transaction_status;

        } catch (\Exception $e) {
            Log::channel('payment')->error('Midtrans Callback Error: '.$e->getMessage(), [
                'event' => 'midtrans_callback_status_query_failed',
                'error_message' => $e->getMessage(),
            ]);

            return ['status' => 400, 'message' => 'Invalid notification payload'];
        }

        $transactionStatus = MidtransStatus::tryFrom($transactionStatusRaw);
        $paymentType = isset($status_response->payment_type) ? $status_response->payment_type : null;

        // Enhance payment type with bank/store details if available
        if ($paymentType === 'bank_transfer' && isset($status_response->va_numbers[0]->bank)) {
            $paymentType .= '-'.$status_response->va_numbers[0]->bank;
        } elseif ($paymentType === 'echannel') {
            $paymentType = 'bank_transfer-mandiri';
        } elseif ($paymentType === 'cstore' && isset($status_response->store)) {
            $paymentType .= '-'.$status_response->store;
        }

        Log::channel('payment')->info('Midtrans webhook callback received', [
            'event' => 'midtrans_webhook_received',
            'order_id' => $orderId,
            'transaction_status' => $transactionStatus?->value ?? $transactionStatusRaw,
            'payment_type' => $paymentType,
        ]);

        return DB::transaction(function () use ($orderId, $transactionStatus, $paymentType) {
            // Kunci baris transaksi ini untuk mencegah eksekusi webhook ganda secara paralel
            $trx = Transaction::where('order_id', $orderId)->lockForUpdate()->first();

            if (! $trx) {
                Log::channel('payment')->error('Midtrans Callback - Transaction not found', [
                    'event' => 'midtrans_transaction_not_found',
                    'order_id' => $orderId,
                ]);

                return ['status' => 404, 'message' => 'Transaction not found'];
            }

            // Mekanisme Pengamanan: Jika transaksi sudah tercatat success di DB,
            // hentikan eksekusi agar tidak terjadi double penambahan saldo
            if ($trx->status === TransactionStatus::SUCCESS) {
                Log::channel('payment')->info('Midtrans Callback - Transaction already success, skipping double processing', [
                    'event' => 'midtrans_duplicate_webhook_ignored',
                    'order_id' => $orderId,
                ]);

                return ['status' => 200, 'message' => 'Transaction already processed'];
            }

            // Ubah status dari Midtrans ke status yang kita gunakan
            if ($transactionStatus === MidtransStatus::CAPTURE || $transactionStatus === MidtransStatus::SETTLEMENT) {
                $trx->status = TransactionStatus::SUCCESS;
                if ($paymentType) {
                    $trx->payment_method = $paymentType;
                }
                $trx->save();

                Log::channel('payment')->info('Midtrans Callback - Updating transaction status to success', [
                    'event' => 'payment_status_updated_success',
                    'order_id' => $orderId,
                    'transaction_id' => $trx->id,
                    'amount' => $trx->total_price,
                ]);

                // Kunci & kurangi stok produk secara atomik
                $product = DigitalProduct::whereKey($trx->product_id)->lockForUpdate()->first();
                if ($product) {
                    $wasOutOfStock = $product->isOutOfStock();
                    $this->decrementStockAndLog($product, (int) $trx->qty, (string) $orderId);
                    $this->notifyIfStockExhausted($product, $wasOutOfStock);
                }

                // Update balance seller
                if ($product && $product->user_id) {
                    $sellerId = $product->user_id;

                    Log::channel('payment')->info('Midtrans Callback - Updating seller balance', [
                        'event' => 'payment_seller_balance_credited',
                        'order_id' => $orderId,
                        'seller_id' => $sellerId,
                        'amount' => $trx->total_price,
                    ]);

                    // Kunci baris user sebelum mengubah balance untuk mencegah race condition dengan payout
                    DB::table('users')
                        ->where('id', $sellerId)
                        ->lockForUpdate()
                        ->increment('balance', $trx->total_price);

                    $checkoutOrigin = Cache::get(self::CHECKOUT_ORIGIN_CACHE_PREFIX.$orderId) ?? $this->resolveRequestOrigin();

                    // Kirim email produk digital secara asynchronous setelah transaksi database commit
                    SendDigitalProductEmailJob::dispatch($product, $trx, is_string($checkoutOrigin) ? $checkoutOrigin : null)->afterCommit();
                }
            } elseif ($transactionStatus === MidtransStatus::CANCEL || $transactionStatus === MidtransStatus::DENY || $transactionStatus === MidtransStatus::EXPIRE) {
                $trx->status = TransactionStatus::FAILED;
                $trx->save();

                Log::channel('payment')->warning('midtrans_webhook_transaction_failed', [
                    'event' => 'midtrans_webhook_transaction_failed',
                    'order_id' => $orderId,
                    'transaction_status' => $transactionStatus->value,
                ]);
            } elseif ($transactionStatus === MidtransStatus::PENDING) {
                $trx->status = TransactionStatus::PENDING;
                $trx->save();

                Log::channel('payment')->info('midtrans_webhook_transaction_pending', [
                    'event' => 'midtrans_webhook_transaction_pending',
                    'order_id' => $orderId,
                ]);
            }

            return ['status' => 200, 'message' => 'Callback processed'];
        });
    }
}
