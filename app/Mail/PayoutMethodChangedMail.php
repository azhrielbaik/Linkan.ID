<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PayoutMethodChangedMail extends Mailable
{
    use Queueable, SerializesModels;

    public User $seller;

    public string $methodType;

    public ?string $bankName;

    public string $maskedAccountNumber;

    public string $changedAt;

    public function __construct(
        User $seller,
        string $methodType,
        ?string $bankName,
        string $accountNumber
    ) {
        $this->seller = $seller;
        $this->methodType = $methodType;
        $this->bankName = $bankName;
        $this->maskedAccountNumber = self::maskAccountNumber($accountNumber);
        $this->changedAt = now()->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';
    }

    public static function maskAccountNumber(string $number): string
    {
        $clean = trim($number);
        $length = strlen($clean);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', max(4, $length - 4)).substr($clean, -4);
    }

    public function build(): static
    {
        return $this->subject('Pemberitahuan Keamanan: Rekening Payout Diperbarui')
            ->view('emails.payout-method-changed')
            ->with([
                'seller' => $this->seller,
                'methodType' => $this->methodType,
                'bankName' => $this->bankName,
                'maskedAccountNumber' => $this->maskedAccountNumber,
                'changedAt' => $this->changedAt,
            ]);
    }
}

