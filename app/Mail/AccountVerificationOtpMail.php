<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AccountVerificationOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $otp,
        public string $userName,
        public int $ttlMinutes = 10,
    ) {}

    public function build(): self
    {
        return $this->subject('Kode OTP Verifikasi Akun Linkan.ID')
            ->view('emails.account_verification_otp');
    }
}

