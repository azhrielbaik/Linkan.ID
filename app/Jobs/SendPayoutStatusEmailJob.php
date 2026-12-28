<?php

namespace App\Jobs;

use App\Mail\PayoutStatusMail;
use App\Mail\SendDigitalProductMail;
use App\Models\PayoutTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPayoutStatusEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        protected int $payoutId,
        protected string $eventStatus,
        protected ?string $baseUrl = null
    ) {
        $this->baseUrl = SendDigitalProductMail::normalizeBaseUrl($baseUrl);
    }

    public function handle(): void
    {
        $payout = PayoutTransaction::with('user')->find($this->payoutId);
        if (! $payout || ! $payout->user || empty($payout->user->email)) {
            return;
        }

        try {
            Mail::to($payout->user->email)
                ->send(new PayoutStatusMail($payout, $this->eventStatus, $this->baseUrl));

            Log::channel('jobs')->info('Payout status email sent successfully', [
                'job' => 'SendPayoutStatusEmailJob',
                'payout_id' => $payout->id,
                'event_status' => $this->eventStatus,
                'recipient_email' => $payout->user->email,
            ]);
        } catch (\Throwable $e) {
            Log::channel('jobs')->error('Failed to send payout status email', [
                'job' => 'SendPayoutStatusEmailJob',
                'payout_id' => $payout->id,
                'event_status' => $this->eventStatus,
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
}

