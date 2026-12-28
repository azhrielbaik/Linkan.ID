<?php

namespace App\Mail;

use App\Models\PayoutTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PayoutStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public PayoutTransaction $payout;

    public string $eventStatus;

    public ?string $detailUrl;

    public ?string $baseUrl;

    public function __construct(PayoutTransaction $payout, string $eventStatus, ?string $baseUrl = null)
    {
        $this->payout = $payout;
        $this->eventStatus = $eventStatus;
        $this->baseUrl = SendDigitalProductMail::normalizeBaseUrl($baseUrl);
        $this->detailUrl = SendDigitalProductMail::buildPublicUrl('/id/admin/payout/'.$payout->id, $this->baseUrl);
    }

    public function build(): static
    {
        $code = $this->payout->payout_code ?: ('#'.$this->payout->id);
        $subject = match ($this->eventStatus) {
            'pending' => "Pengajuan Penarikan Dana {$code} Diterima",
            'on_hold' => "Penarikan Dana {$code} Ditahan Sementara",
            'completed', 'approved' => "Dana Penarikan {$code} Berhasil Ditransfer",
            'rejected' => "Penarikan Dana {$code} Ditolak",
            default => "Pembaruan Status Penarikan Dana {$code}",
        };

        return $this->subject($subject)
            ->view('emails.payout-status')
            ->with([
                'payout' => $this->payout,
                'eventStatus' => $this->eventStatus,
                'detailUrl' => $this->detailUrl,
                'code' => $code,
            ]);
    }
}

