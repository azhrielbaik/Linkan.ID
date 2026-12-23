<?php

namespace Tests\Feature;

use App\Models\Appearance;
use App\Models\Shortlink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ShortlinkSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_is_encrypted_hidden_from_serialization_and_only_visible_to_owner(): void
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'title' => 'Tautan Rahasia',
            'slug' => 'rahasia-link',
            'destination' => 'https://example.com/private',
        ]);

        $this->actingAs($user)->put(route('admin.shortlinks.update', $shortlink), [
            'title' => 'Tautan Rahasia',
            'slug' => 'rahasia-link',
            'password' => 'SuperSecret!2026',
            'password_section_submitted' => '1',
        ])->assertRedirect();

        $shortlink->refresh();
        $this->assertNotSame('SuperSecret!2026', $shortlink->password);
        $this->assertTrue($shortlink->isPasswordEncrypted());
        $this->assertSame('SuperSecret!2026', $shortlink->getPlaintextPassword());
        $this->assertTrue($shortlink->matchesPassword('SuperSecret!2026'));
        $this->assertFalse($shortlink->matchesPassword('WrongPassword'));
        $this->assertArrayNotHasKey('password', $shortlink->toArray());

        $indexResponse = $this->actingAs($user)->get('/id/admin/shortlinks');
        $indexResponse->assertOk();
        $indexResponse->assertSee('data-has-password="1"', false);
        $indexResponse->assertSee('data-password-recoverable="1"', false);
        $indexResponse->assertSee('data-password="SuperSecret!2026"', false);
        $indexResponse->assertDontSee('Hapus kunci kata sandi saat ini', false);

        $publicResponse = $this->get(route('shortlink.password.form', ['locale' => 'id', 'slug' => 'rahasia-link']));
        $publicResponse->assertOk();
        $publicResponse->assertDontSee('SuperSecret!2026', false);
    }

    public function test_blank_password_outside_password_tab_keeps_existing_and_submitting_empty_in_password_tab_clears_it(): void
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'title' => 'Awal',
            'slug' => 'keep-pwd',
            'destination' => 'https://example.com',
            'password' => Hash::make('TetapSama123'),
        ]);

        $originalHash = $shortlink->password;

        $this->actingAs($user)->put(route('admin.shortlinks.update', $shortlink), [
            'title' => 'Diubah',
            'slug' => 'keep-pwd',
            'password' => '',
            'password_section_submitted' => '0',
        ])->assertRedirect();

        $shortlink->refresh();
        $this->assertSame('Diubah', $shortlink->title);
        $this->assertSame($originalHash, $shortlink->password);
        $this->assertTrue($shortlink->matchesPassword('TetapSama123'));

        $this->actingAs($user)->put(route('admin.shortlinks.update', $shortlink), [
            'title' => 'Diubah',
            'slug' => 'keep-pwd',
            'password' => '',
            'password_section_submitted' => '1',
        ])->assertRedirect();

        $shortlink->refresh();
        $this->assertNull($shortlink->password);
    }

    public function test_changing_password_invalidates_existing_unlocked_session(): void
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'rotate-pwd',
            'destination' => 'https://example.com/target',
            'password' => Hash::make('old-password'),
        ]);

        $this->post(route('shortlink.password.verify', ['locale' => 'id', 'slug' => 'rotate-pwd']), [
            'password' => 'old-password',
        ])->assertRedirect('/rotate-pwd');

        $this->get('/rotate-pwd')->assertRedirect('https://example.com/target');

        $this->actingAs($user)->put(route('admin.shortlinks.update', $shortlink), [
            'slug' => 'rotate-pwd',
            'password' => 'new-password',
        ])->assertRedirect();

        $this->get('/rotate-pwd')
            ->assertRedirect(route('shortlink.password.form', ['locale' => 'id', 'slug' => 'rotate-pwd']));
    }

    public function test_legacy_plaintext_password_verifies_and_upgrades_to_encrypted(): void
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'legacy-pwd',
            'destination' => 'https://example.com/legacy',
            'password' => 'legacy123',
        ]);

        $this->post('/id/p/legacy-pwd', ['password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->post('/id/p/legacy-pwd', ['password' => 'legacy123'])
            ->assertRedirect('/legacy-pwd');

        $shortlink->refresh();
        $this->assertNotSame('legacy123', $shortlink->password);
        $this->assertTrue($shortlink->isPasswordEncrypted());
        $this->assertSame('legacy123', $shortlink->getPlaintextPassword());
    }

    public function test_password_verification_is_rate_limited(): void
    {
        $user = User::factory()->create();
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'brute-target',
            'destination' => 'https://example.com',
            'password' => Hash::make('correct-password'),
        ]);

        for ($i = 0; $i < 4; $i++) {
            $response = $this->post('/id/p/brute-target', ['password' => 'guess-'.$i]);
            $response->assertStatus(302);
            $response->assertSessionHasErrors('password');
        }

        // 5th failed attempt triggers progressive lockout (60s)
        $lockoutResponse = $this->post('/id/p/brute-target', ['password' => 'guess-final']);
        $lockoutResponse->assertStatus(429);
        $lockoutResponse->assertHeader('Retry-After', '60');
        $lockoutResponse->assertSee('lockoutNotice', false);

        // Even the correct password is blocked while locked out
        $blockedValid = $this->post('/id/p/brute-target', ['password' => 'correct-password']);
        $blockedValid->assertStatus(429);
        $this->assertNotEmpty($blockedValid->headers->get('Retry-After'));

        // Reloading the form continues showing the active lockout countdown
        $formResponse = $this->get('/id/p/brute-target');
        $formResponse->assertOk();
        $formResponse->assertSee('lockoutTimer', false);
    }

    public function test_progressive_lockout_escalates_on_repeated_strikes(): void
    {
        $user = User::factory()->create();
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'escalate-target',
            'destination' => 'https://example.com',
            'password' => Hash::make('secret'),
        ]);

        $expectedDurations = [60, 300, 900];

        foreach ($expectedDurations as $strikeIndex => $expectedSeconds) {
            $response = null;
            for ($i = 0; $i < 5; $i++) {
                $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
                    ->post('/id/p/escalate-target', ['password' => 'wrong-'.$strikeIndex.'-'.$i]);
            }

            $response->assertStatus(429);
            $this->assertGreaterThanOrEqual($expectedSeconds - 2, (int) $response->headers->get('Retry-After'));
            $this->assertLessThanOrEqual($expectedSeconds, (int) $response->headers->get('Retry-After'));

            $this->travel($expectedSeconds + 2)->seconds();
        }
    }

    public function test_distributed_brute_force_triggers_global_shortlink_cooldown(): void
    {
        $user = User::factory()->create();
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'distributed-target',
            'destination' => 'https://example.com',
            'password' => Hash::make('correct-password'),
        ]);

        // 10 distinct IPs each make 3 wrong guesses = 30 total (below per-IP limit of 5)
        $lastResponse = null;
        for ($ip = 1; $ip <= 10; $ip++) {
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $lastResponse = $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$ip}"])
                    ->post('/id/p/distributed-target', ['password' => "bot-{$ip}-{$attempt}"]);
            }
        }

        $lastResponse->assertStatus(429);
        $lastResponse->assertHeader('Retry-After', '300');

        // A brand-new IP is also blocked during the global cooldown
        $freshIpResponse = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.250'])
            ->post('/id/p/distributed-target', ['password' => 'correct-password']);
        $freshIpResponse->assertStatus(429);
    }

    public function test_user_token_lockout_persists_even_when_ip_changes(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        Shortlink::create([
            'user_id' => $owner->id,
            'slug' => 'token-lock-target',
            'destination' => 'https://example.com',
            'password' => Hash::make('correct-password'),
        ]);

        $response = null;
        for ($i = 1; $i <= 5; $i++) {
            $response = $this->actingAs($attacker)
                ->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])
                ->post('/id/p/token-lock-target', ['password' => 'wrong-'.$i]);
        }

        $response->assertStatus(429);
        $response->assertHeader('Retry-After', '60');

        // Same authenticated user token switching to a 6th IP is still locked out
        $this->actingAs($attacker)
            ->withServerVariables(['REMOTE_ADDR' => '192.0.2.200'])
            ->post('/id/p/token-lock-target', ['password' => 'correct-password'])
            ->assertStatus(429);
    }

    public function test_rotating_user_tokens_on_same_ip_still_triggers_ip_lockout(): void
    {
        $owner = User::factory()->create();
        Shortlink::create([
            'user_id' => $owner->id,
            'slug' => 'cookie-rotation-target',
            'destination' => 'https://example.com',
            'password' => Hash::make('correct-password'),
        ]);

        $response = null;
        for ($i = 1; $i <= 10; $i++) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
                ->withCookie('linkan_visitor', 'rotated-token-'.$i)
                ->post('/id/p/cookie-rotation-target', ['password' => 'wrong-'.$i]);
        }

        $response->assertStatus(429);
        $response->assertHeader('Retry-After', '60');
    }

    public function test_password_form_sets_visitor_token_cookie_for_guests(): void
    {
        $owner = User::factory()->create();
        Shortlink::create([
            'user_id' => $owner->id,
            'slug' => 'guest-cookie-target',
            'destination' => 'https://example.com',
            'password' => Hash::make('secret'),
        ]);

        $this->get('/id/p/guest-cookie-target')
            ->assertOk()
            ->assertCookie('linkan_visitor');
    }

    public function test_password_verification_rejects_array_and_oversized_input(): void
    {
        $user = User::factory()->create();
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'type-check',
            'destination' => 'https://example.com',
            'password' => Hash::make('valid'),
        ]);

        $this->post('/id/p/type-check', ['password' => ['evil']])
            ->assertSessionHasErrors('password');

        $this->post('/id/p/type-check', ['password' => str_repeat('a', 129)])
            ->assertSessionHasErrors('password');
    }

    public function test_unsafe_destination_schemes_are_rejected_and_blocked(): void
    {
        $user = User::factory()->create();

        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'ftp://example.com/file'] as $unsafeUrl) {
            $this->actingAs($user)->post(route('admin.shortlinks.store'), [
                'slug' => 'safe-slug-'.md5($unsafeUrl),
                'destination' => $unsafeUrl,
            ])->assertSessionHasErrors('destination');
        }

        // Defense in depth: even a legacy unsafe DB record must not redirect
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'legacy-xss-redirect',
            'destination' => 'javascript:alert(document.cookie)',
        ]);

        $this->get('/legacy-xss-redirect')->assertStatus(400);
    }

    public function test_reserved_slugs_and_microsite_alias_hijacking_are_blocked(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();

        Appearance::create([
            'user_id' => $owner->id,
            'name' => 'Toko Korban',
            'alias' => 'toko-korban',
        ]);

        foreach (['admin', 'ADMIN', 'login', 'midtrans', 'p'] as $reserved) {
            $this->actingAs($attacker)->post(route('admin.shortlinks.store'), [
                'slug' => $reserved,
                'destination' => 'https://evil.example',
            ])->assertSessionHasErrors('slug');
        }

        $this->actingAs($attacker)->post(route('admin.shortlinks.store'), [
            'slug' => 'Toko-Korban',
            'destination' => 'https://evil.example',
        ])->assertSessionHasErrors('slug');

        $attackerLink = Shortlink::create([
            'user_id' => $attacker->id,
            'slug' => 'normal-link',
            'destination' => 'https://evil.example',
        ]);

        $this->actingAs($attacker)->put(route('admin.shortlinks.update', $attackerLink), [
            'slug' => 'toko-korban',
        ])->assertSessionHasErrors('slug');
    }

    public function test_case_insensitive_duplicate_slug_is_rejected(): void
    {
        $user = User::factory()->create();
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'MyPromo',
            'destination' => 'https://example.com',
        ]);

        $this->actingAs($user)->post(route('admin.shortlinks.store'), [
            'slug' => 'mypromo',
            'destination' => 'https://example.com/other',
        ])->assertSessionHasErrors('slug');
    }

    public function test_owner_isolation_blocks_idor_on_update_and_analytics(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $shortlink = Shortlink::create([
            'user_id' => $owner->id,
            'title' => 'Milik Owner',
            'slug' => 'owner-only',
            'destination' => 'https://example.com',
            'password' => Hash::make('owner-pass'),
        ]);

        $this->actingAs($otherUser)->put('/id/admin/shortlinks/'.$shortlink->id, [
            'title' => 'Dibajak',
            'slug' => 'owner-only',
            'remove_password' => '1',
        ])->assertStatus(404);

        $shortlink->refresh();
        $this->assertSame('Milik Owner', $shortlink->title);
        $this->assertTrue(Hash::check('owner-pass', $shortlink->password));

        $this->actingAs($otherUser)->get('/id/admin/shortlinks/'.$shortlink->id.'/analytics')
            ->assertStatus(404);

        $this->actingAs($otherUser)->get('/id/admin/shortlinks/'.$shortlink->id.'/analytics/chart')
            ->assertStatus(404);

        $this->actingAs($otherUser)->delete('/id/admin/shortlinks/'.$shortlink->id)
            ->assertStatus(404);

        $this->assertDatabaseHas('shortlinks', ['id' => $shortlink->id]);
    }

    public function test_protected_and_expired_responses_prevent_http_caching(): void
    {
        $user = User::factory()->create();
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'cached-pwd',
            'destination' => 'https://example.com',
            'password' => Hash::make('secret'),
        ]);
        Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'cached-exp',
            'destination' => 'https://example.com',
            'expires_at' => now()->subMinute(),
        ]);

        foreach (['/cached-pwd', '/id/p/cached-pwd', '/cached-exp'] as $url) {
            $cacheControl = (string) $this->get($url)->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertStringContainsString('private', $cacheControl);
        }
    }

    public function test_xss_payload_in_title_and_description_is_escaped(): void
    {
        $user = User::factory()->create();
        $payload = '<script>alert("xss")</script>';

        Shortlink::create([
            'user_id' => $user->id,
            'title' => $payload,
            'description' => $payload,
            'slug' => 'xss-test',
            'destination' => 'https://example.com',
        ]);

        $response = $this->actingAs($user)->get('/id/admin/shortlinks');
        $response->assertOk();
        $response->assertDontSee($payload, false);
        $response->assertSee(e($payload), false);
    }
}
