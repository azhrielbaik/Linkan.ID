<?php

namespace App\Jobs;

use App\Mail\SendDigitalProductMail;
use App\Models\DigitalProduct;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendDigitalProductEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    protected $product;

    protected $transaction;

    protected ?string $baseUrl;

    public function __construct(DigitalProduct $product, $transaction, ?string $baseUrl = null)
    {
        $this->product = $product;
        $this->transaction = $transaction;
        $this->baseUrl = SendDigitalProductMail::normalizeBaseUrl($baseUrl);
    }

    public function handle()
    {
        try {
            Mail::to($this->transaction->buyer_email)
                ->send(new SendDigitalProductMail($this->product, $this->transaction->buyer_name, $this->transaction, $this->baseUrl ?? null));

            Log::channel('jobs')->info('Digital product email sent successfully', [
                'job' => 'SendDigitalProductEmailJob',
                'product_id' => $this->product->id,
                'recipient_email' => $this->transaction->buyer_email,
            ]);
        } catch (\Throwable $e) {
            Log::channel('jobs')->error('Failed to send digital product email', [
                'job' => 'SendDigitalProductEmailJob',
                'product_id' => $this->product->id,
                'recipient_email' => $this->transaction->buyer_email,
                'error_message' => $e->getMessage(),
                'attempt_number' => $this->attempts(),
            ]);

            if ($this->attempts() < $this->tries) {
                $this->release(60);

                return;
            }

            $this->fail($e);
        }
    }

    public function failed(\Throwable $exception)
    {
        Log::channel('jobs')->error('Send digital product email job failed permanently', [
            'job' => 'SendDigitalProductEmailJob',
            'product_id' => $this->product->id,
            'recipient_email' => $this->transaction->buyer_email,
            'error_message' => $exception->getMessage(),
            'attempt_number' => $this->attempts(),
        ]);
    }
}
