<?php

namespace App\Jobs;

use App\Mail\PayoutMethodChangedMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPayoutMethodChangedEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        protected int $userId,
        protected string $methodType,
        protected ?string $bankName,
        protected string $accountNumber
    ) {}

    public function handle(): void
    {
        $seller = User::find($this->userId);
        if (! $seller || empty($seller->email)) {
            return;
        }

        try {
            Mail::to($seller->email)->send(new PayoutMethodChangedMail(
                $seller,
                $this->methodType,
                $this->bankName,
                $this->accountNumber
            ));

            Log::channel('jobs')->info('Payout method changed security email sent', [
                'job' => 'SendPayoutMethodChangedEmailJob',
                'user_id' => $seller->id,
                'method_type' => $this->methodType,
            ]);
        } catch (\Throwable $e) {
            Log::channel('jobs')->error('Failed to send payout method changed email', [
                'job' => 'SendPayoutMethodChangedEmailJob',
                'user_id' => $seller->id,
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

