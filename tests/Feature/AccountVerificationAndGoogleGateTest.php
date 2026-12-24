<?php

namespace Tests\Feature;

use App\Mail\AccountVerificationOtpMail;
use App\Models\AccountVerificationOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AccountVerificationAndGoogleGateTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_account_page_shows_account_verification_instead_of_connected_services(): void
    {
        $unverified = User::factory()->create([
            'role' => 'admin_seller',
            'email_verified_at' => null,
        ]);

        $this->actingAs($unverified)
            ->get(route('admin.account'))
            ->assertOk()
            ->assertSee('Verifikasi Akun')
            ->assertSee('Kirim Kode')
            ->assertDontSee('Layanan Terhubung');

        $verified = User::factory()->create([
            'role' => 'admin_seller',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($verified)
            ->get(route('admin.account'))
            ->assertOk()
            ->assertSee('Akun Terverifikasi')
            ->assertSee('Login dengan Google sudah aktif');
    }

    public function test_unverified_user_cannot_login_with_google_until_otp_verified(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'seller.unverified@example.com',
            'password' => Hash::make('SecretPass123'),
            'google_id' => null,
            'email_verified_at' => null,
            'role' => 'admin_seller',
        ]);

        RateLimiter::clear('account_verify_otp_cooldown|'.$user->id);
        RateLimiter::clear('account_verify_otp_req|'.$user->id);

        // 1. Before verification, Google login is blocked
        $socialiteUser = new SocialiteUser;
        $socialiteUser->id = 'google-user-404';
        $socialiteUser->name = $user->name;
        $socialiteUser->email = $user->email;

        $mockProvider = Mockery::mock(SocialiteProvider::class);
        $mockProvider->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($mockProvider);

        $this->withSession(['google_intent' => 'login'])
            ->get(route('google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);

        // 2. User logs in with email/password and requests verification OTP
        $this->actingAs($user)
            ->post(route('admin.account.verify.request-otp'))
            ->assertRedirect(route('admin.account'))
            ->assertSessionHas('account_verify_otp_sent', true);

        $capturedOtp = null;
        Mail::assertSent(AccountVerificationOtpMail::class, function (AccountVerificationOtpMail $mail) use ($user, &$capturedOtp) {
            $capturedOtp = $mail->otp;

            return $mail->hasTo($user->email);
        });

        $this->assertNotNull($capturedOtp);
        $this->assertDatabaseHas('account_verification_otps', [
            'user_id' => $user->id,
            'email' => $user->email,
        ]);

        // 3. Wrong OTP fails
        $this->actingAs($user)
            ->post(route('admin.account.verify.confirm-otp'), [
                'account_verify_otp' => $capturedOtp === '000000' ? '111111' : '000000',
            ])
            ->assertSessionHasErrors('account_verify_otp');
        $this->assertNull($user->fresh()->email_verified_at);

        // 4. Correct OTP verifies account and deletes OTP record
        $this->actingAs($user)
            ->post(route('admin.account.verify.confirm-otp'), [
                'account_verify_otp' => $capturedOtp,
            ])
            ->assertRedirect(route('admin.account'))
            ->assertSessionHas('success');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('account_verification_otps', ['user_id' => $user->id]);

        // 5. Logout and now Google login succeeds
        $this->post(route('logout'));

        $mockProvider2 = Mockery::mock(SocialiteProvider::class);
        $mockProvider2->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($mockProvider2);

        $this->withSession(['google_intent' => 'login'])
            ->get(route('google.callback'))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-user-404', $user->fresh()->google_id);
    }

    public function test_expired_verification_otp_is_rejected(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
            'role' => 'admin_seller',
        ]);

        AccountVerificationOtp::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'otp_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->post(route('admin.account.verify.confirm-otp'), [
                'account_verify_otp' => '123456',
            ])
            ->assertSessionHasErrors('account_verify_otp');

        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('account_verification_otps', ['user_id' => $user->id]);
    }
}

