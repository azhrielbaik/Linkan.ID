<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordResetEnumerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_does_not_enumerate_unregistered_email(): void
    {
        $existingUser = User::factory()->create([
            'email' => 'registered_user@example.com',
        ]);

        // 1. Submit existing email
        $responseExisting = $this->post(route('password.request-otp'), [
            'email' => 'registered_user@example.com',
        ]);

        // 2. Submit non-existing email
        $responseNonExisting = $this->post(route('password.request-otp'), [
            'email' => 'unregistered_random_user@example.com',
        ]);

        // Both must redirect to the verify-otp route to prevent email enumeration
        $responseExisting->assertRedirect();
        $responseNonExisting->assertRedirect();

        $this->assertStringContainsString('verify-otp', (string) $responseExisting->headers->get('Location'));
        $this->assertStringContainsString('verify-otp', (string) $responseNonExisting->headers->get('Location'));
    }

    public function test_registered_user_can_view_verify_otp_page(): void
    {
        $user = User::factory()->create([
            'email' => 'legitimate_user@example.com',
        ]);

        $this->post(route('password.request-otp'), [
            'email' => 'legitimate_user@example.com',
        ]);

        $token = session('reset_token');
        $this->assertNotEmpty($token);

        $response = $this->get(route('password.verify-otp', ['token' => $token]));
        $response->assertStatus(200);
        $response->assertViewIs('auth.verify-otp');
    }

    public function test_unregistered_email_can_view_verify_otp_page_without_breaking(): void
    {
        $this->post(route('password.request-otp'), [
            'email' => 'ghost_unregistered@example.com',
        ]);

        $token = session('reset_token');
        $this->assertNotEmpty($token);

        $response = $this->get(route('password.verify-otp', ['token' => $token]));
        $response->assertStatus(200);
        $response->assertViewIs('auth.verify-otp');
    }

    public function test_failed_otp_mail_marks_request_rejected_and_does_not_log_sent(): void
    {
        $user = User::factory()->create([
            'email' => 'smtp_fail@example.com',
        ]);

        \Illuminate\Support\Facades\Mail::shouldReceive('to')
            ->once()
            ->with($user->email)
            ->andThrow(new \RuntimeException('SMTP BadCredentials'));

        $response = $this->from(route('password.request'))
            ->followingRedirects()
            ->post(route('password.request-otp'), [
                'email' => $user->email,
            ]);

        $response->assertOk();
        $response->assertSee('otpFailedModal', false);
        $response->assertSee('Kode OTP Gagal Dikirim');
        $response->assertSee('Coba Lagi');

        $this->assertDatabaseHas('password_reset_requests', [
            'user_id' => $user->id,
            'status' => 'rejected',
            'admin_notes' => 'Gagal mengirim email OTP melalui SMTP',
        ]);

        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'password_reset_otp_sent',
        ]);
    }

    public function test_otp_email_uses_five_minute_expiry_and_logs_after_send(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $user = User::factory()->create([
            'email' => 'smtp_ok@example.com',
        ]);

        $response = $this->post(route('password.request-otp'), [
            'email' => $user->email,
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('verify-otp', (string) $response->headers->get('Location'));

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ResetPasswordOtpMail::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email) && $mail->expiresInMinutes === 5;
        });

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'password_reset_otp_sent',
        ]);
    }

    public function test_transient_smtp_timeout_retries_once_and_succeeds(): void
    {
        $user = User::factory()->create([
            'email' => 'smtp_retry@example.com',
        ]);

        $attempt = 0;
        $pendingMail = \Mockery::mock(\Illuminate\Mail\PendingMail::class);
        $pendingMail->shouldReceive('send')
            ->twice()
            ->andReturnUsing(function () use (&$attempt) {
                $attempt++;
                if ($attempt === 1) {
                    throw new \RuntimeException('Connection could not be established with host "smtp.gmail.com:587": Connection timed out');
                }

                return null;
            });

        \Illuminate\Support\Facades\Mail::shouldReceive('to')
            ->twice()
            ->with($user->email)
            ->andReturn($pendingMail);

        $response = $this->post(route('password.request-otp'), [
            'email' => $user->email,
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('verify-otp', (string) $response->headers->get('Location'));
        $this->assertSame(2, $attempt);

        $this->assertDatabaseHas('password_reset_requests', [
            'user_id' => $user->id,
            'status' => 'approved',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'password_reset_otp_sent',
        ]);
    }
}
