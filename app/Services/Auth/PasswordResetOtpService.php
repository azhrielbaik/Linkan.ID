<?php

namespace App\Services\Auth;

use App\Mail\ResetPasswordOtpMail;
use App\Models\ActivityLog;
use App\Models\PasswordResetRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PasswordResetOtpService
{
    private const OTP_EXPIRY_MINUTES = 5;

    private const MAX_MAIL_ATTEMPTS = 2;

    private function sendOtpMailWithRetry(string $email, string $otp, string $userName, int $expiresMinutes): void
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                Mail::to($email)->send(new ResetPasswordOtpMail($otp, $userName, $expiresMinutes));

                return;
            } catch (Exception $e) {
                $isTransientTimeout = $this->isTransientMailConnectionError($e);

                if (! $isTransientTimeout || $attempt >= self::MAX_MAIL_ATTEMPTS) {
                    throw $e;
                }

                Log::warning('SMTP timeout saat kirim OTP, mencoba ulang...', [
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                ]);
                usleep(300000);
            }
        }
    }

    private function isTransientMailConnectionError(Exception $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'connection could not be established')
            || str_contains($message, 'timed out')
            || str_contains($message, 'stream_socket_client')
            || str_contains($message, 'connection reset');
    }

    public function requestOtp(string $email, string $ip): array
    {
        $normalizedEmail = strtolower(trim($email));
        $requestKey = 'password-reset-request|'.$ip.'|'.hash('sha256', $normalizedEmail);

        if (RateLimiter::tooManyAttempts($requestKey, 3)) {
            return [
                'success' => true,
                'message' => 'Jika email terdaftar, instruksi reset password akan dikirim.',
            ];
        }
        RateLimiter::hit($requestKey, 900);

        $user = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        if (! $user) {
            $dummyToken = Str::random(64);
            Cache::put('dummy_reset_'.$dummyToken, [
                'email' => ActivityLog::maskEmail($normalizedEmail),
                'token' => $dummyToken,
            ], now()->addMinutes(3));

            return [
                'success' => true,
                'token' => $dummyToken,
                'reset_request_id' => 0,
                'message' => 'Kode OTP 4 digit telah dikirim ke email Anda jika terdaftar. Silakan periksa inbox atau folder spam.',
            ];
        }

        $otp = str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
        $resetToken = Str::random(64);
        $expiresMinutes = self::OTP_EXPIRY_MINUTES;

        $resetRequest = DB::transaction(function () use ($user, $resetToken, $otp, $expiresMinutes) {
            PasswordResetRequest::where('user_id', $user->id)
                ->whereIn('status', ['pending', 'approved'])
                ->update([
                    'status' => 'rejected',
                    'admin_notes' => 'Digantikan oleh permintaan kode OTP baru',
                    'resolved_at' => now(),
                ]);

            return PasswordResetRequest::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'reset_token_hash' => hash('sha256', $resetToken),
                'reason' => 'Permintaan reset password via email OTP',
                'otp_hash' => Hash::make($otp),
                'status' => 'approved',
                'expires_at' => now()->addMinutes($expiresMinutes),
                'resolved_at' => now(),
            ]);
        });

        try {
            $this->sendOtpMailWithRetry($user->email, $otp, $user->name ?? 'Pengguna', $expiresMinutes);
        } catch (Exception $e) {
            Log::error('Gagal mengirim email OTP Reset Password: '.$e->getMessage(), [
                'user_id' => $user->id,
                'reset_request_id' => $resetRequest->id,
            ]);

            $resetRequest->update([
                'status' => 'rejected',
                'admin_notes' => 'Gagal mengirim email OTP melalui SMTP',
                'resolved_at' => now(),
            ]);

            return [
                'success' => false,
                'mail_failed' => true,
                'message' => 'Kode OTP gagal dikirim karena kendala koneksi ke server email. Silakan coba lagi.',
            ];
        }

        ActivityLogger::log(
            'password_reset_otp_sent',
            "Kode OTP verifikasi reset password dikirimkan ke {$user->email}.",
            ['user_id' => $user->id, 'email' => $user->email]
        );

        return [
            'success' => true,
            'token' => $resetToken,
            'reset_request_id' => $resetRequest->id,
            'message' => 'Kode OTP 4 digit telah dikirim ke email Anda. Silakan periksa inbox atau folder spam.',
        ];
    }

    public function getVerifyData(?string $token): ?array
    {
        if (! $token) {
            return null;
        }

        $dummy = Cache::get('dummy_reset_'.$token);
        if ($dummy) {
            return [
                'email' => $dummy['email'],
                'token' => $token,
                'latestRequest' => (object) [
                    'id' => 0,
                    'created_at' => now(),
                    'expires_at' => now()->addMinute(),
                    'email' => $dummy['email'],
                ],
            ];
        }

        $latestRequest = PasswordResetRequest::where('reset_token_hash', hash('sha256', $token))
            ->where('status', 'approved')
            ->first();

        if (! $latestRequest || $latestRequest->used_at) {
            return null;
        }

        return [
            'email' => ActivityLog::maskEmail($latestRequest->email),
            'token' => $token,
            'latestRequest' => $latestRequest,
        ];
    }

    public function resendOtp(string $token, string $ip): array
    {
        $tokenHash = hash('sha256', $token);
        $resendKey = 'password-reset-resend|'.$ip.'|'.$tokenHash;

        if (RateLimiter::tooManyAttempts($resendKey, 1)) {
            return [
                'success' => false,
                'message' => 'Silakan tunggu sebentar sebelum meminta kode baru.',
                'token' => $token,
            ];
        }

        if (Cache::has('dummy_reset_'.$token)) {
            $newToken = Str::random(64);
            $dummy = Cache::get('dummy_reset_'.$token);
            Cache::put('dummy_reset_'.$newToken, $dummy, now()->addMinutes(3));

            return [
                'success' => true,
                'token' => $newToken,
                'reset_request_id' => 0,
                'message' => 'Kode OTP baru telah dikirimkan ke email Anda jika terdaftar.',
            ];
        }

        $resetRequest = PasswordResetRequest::with('user')
            ->where('reset_token_hash', $tokenHash)
            ->where('status', 'approved')
            ->first();

        if (! $resetRequest || $resetRequest->used_at || ! $resetRequest->user) {
            return [
                'success' => false,
                'invalid' => true,
                'message' => 'Tautan reset password tidak valid atau sudah kedaluwarsa.',
            ];
        }

        RateLimiter::hit($resendKey, 60);
        $otp = str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
        $newToken = Str::random(64);

        $resetRequest->update([
            'status' => 'rejected',
            'resolved_at' => now(),
        ]);

        $newRequest = PasswordResetRequest::create([
            'user_id' => $resetRequest->user_id,
            'email' => $resetRequest->email,
            'reset_token_hash' => hash('sha256', $newToken),
            'reason' => 'Permintaan ulang kode OTP reset password',
            'otp_hash' => Hash::make($otp),
            'status' => 'approved',
            'expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
            'resolved_at' => now(),
        ]);

        try {
            $this->sendOtpMailWithRetry(
                $resetRequest->email,
                $otp,
                $resetRequest->user->name ?? 'Pengguna',
                self::OTP_EXPIRY_MINUTES
            );
        } catch (Exception $e) {
            Log::error('Gagal mengirim ulang email OTP Reset Password: '.$e->getMessage(), [
                'user_id' => $resetRequest->user_id,
                'reset_request_id' => $newRequest->id,
            ]);
            $newRequest->update([
                'status' => 'rejected',
                'admin_notes' => 'Gagal mengirim ulang email OTP melalui SMTP',
                'resolved_at' => now(),
            ]);

            return [
                'success' => false,
                'mail_failed' => true,
                'message' => 'Kode OTP gagal dikirim karena kendala koneksi ke server email. Silakan coba lagi.',
                'token' => $token,
            ];
        }

        ActivityLogger::log(
            'password_reset_otp_sent',
            "Kode OTP verifikasi reset password dikirim ulang ke {$resetRequest->email}.",
            ['user_id' => $resetRequest->user_id, 'email' => $resetRequest->email]
        );

        return [
            'success' => true,
            'token' => $newToken,
            'reset_request_id' => $newRequest->id,
            'message' => 'Kode OTP baru telah dikirim ke email Anda.',
        ];
    }

    public function checkOtpStatus(?string $token): string
    {
        if (! $token) {
            return 'error';
        }

        if (Cache::has('dummy_reset_'.$token)) {
            return 'approved';
        }

        $req = PasswordResetRequest::where('reset_token_hash', hash('sha256', $token))->first();

        if (! $req) {
            return 'none';
        }

        if ($req->isExpired() || $req->used_at) {
            return 'expired';
        }

        return (string) $req->status;
    }

    public function verifyOtp(string $token, string $otpCode, string $ip): array
    {
        if (Cache::has('dummy_reset_'.$token)) {
            Hash::check($otpCode, '$2y$12$e0MYzXyjpJS7Pd0RVvHwHeT9oK4gRkLq40a1oE96v5p5q0bK4h.Gy');

            return [
                'success' => false,
                'message' => 'Kode OTP yang Anda masukkan salah atau telah kedaluwarsa.',
            ];
        }

        $resetReq = PasswordResetRequest::where('reset_token_hash', hash('sha256', $token))
            ->where('status', 'approved')
            ->first();

        if (! $resetReq) {
            return [
                'success' => false,
                'message' => 'Tidak ada kode OTP aktif yang ditemukan. Silakan minta kode baru.',
            ];
        }

        if ($resetReq->isExpired() || $resetReq->used_at) {
            return [
                'success' => false,
                'message' => 'Kode verifikasi telah kedaluwarsa. Silakan minta kode baru.',
            ];
        }

        $otpKey = 'password-reset-otp|'.$ip.'|'.$resetReq->id;
        if ($resetReq->attempts >= 5 || RateLimiter::tooManyAttempts($otpKey, 5)) {
            return [
                'success' => false,
                'message' => 'Terlalu banyak percobaan OTP. Silakan minta kode baru.',
            ];
        }

        $resetReq->increment('attempts');
        RateLimiter::hit($otpKey, 900);

        if (! Hash::check(trim($otpCode), $resetReq->otp_hash)) {
            return [
                'success' => false,
                'message' => 'Kode OTP salah. Silakan periksa kembali.',
            ];
        }

        RateLimiter::clear($otpKey);

        return [
            'success' => true,
            'reset_request_id' => $resetReq->id,
        ];
    }

    public function resetPassword(int $requestId, string $newPassword): array
    {
        $resetRequest = PasswordResetRequest::with('user')->find($requestId);
        if (! $resetRequest || $resetRequest->status !== 'approved' || $resetRequest->isExpired() || $resetRequest->used_at) {
            return [
                'success' => false,
                'message' => 'Sesi reset password tidak valid atau sudah kedaluwarsa.',
            ];
        }

        $user = $resetRequest->user;
        if (! $user) {
            return [
                'success' => false,
                'message' => 'User not found.',
            ];
        }

        DB::transaction(function () use ($user, $newPassword, $resetRequest) {
            $user->update([
                'password' => Hash::make($newPassword),
            ]);

            $resetRequest->update([
                'status' => 'completed',
                'resolved_at' => now(),
                'used_at' => now(),
            ]);

            ActivityLogger::log(
                'password_reset_success',
                "User {$user->name} ({$user->email}) berhasil memperbarui password baru.",
                ['user_id' => $user->id, 'email' => $user->email]
            );
        });

        return ['success' => true];
    }
}
