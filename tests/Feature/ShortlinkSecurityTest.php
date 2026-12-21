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

    public function test_password_is_hashed_hidden_from_serialization_and_never_leaked_in_html(): void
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
        ])->assertRedirect();

        $shortlink->refresh();
        $this->assertNotSame('SuperSecret!2026', $shortlink->password);
        $this->assertTrue(Hash::check('SuperSecret!2026', $shortlink->password));
        $this->assertArrayNotHasKey('password', $shortlink->toArray());

        $indexResponse = $this->actingAs($user)->get('/id/admin/shortlinks');
        $indexResponse->assertOk();
        $indexResponse->assertDontSee('SuperSecret!2026', false);
        $indexResponse->assertDontSee('data-password=', false);
        $indexResponse->assertSee('data-has-password="1"', false);
    }

    public function test_blank_password_keeps_existing_and_remove_flag_clears_it(): void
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
        ])->assertRedirect();

        $shortlink->refresh();
        $this->assertSame('Diubah', $shortlink->title);
        $this->assertSame($originalHash, $shortlink->password);

        $this->actingAs($user)->put(route('admin.shortlinks.update', $shortlink), [
            'title' => 'Diubah',
            'slug' => 'keep-pwd',
            'remove_password' => '1',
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

    public function test_legacy_plaintext_password_verifies_and_upgrades_to_hash(): void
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
        $this->assertTrue(Hash::check('legacy123', $shortlink->password));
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

        for ($i = 0; $i < 10; $i++) {
            $response = $this->post('/id/p/brute-target', ['password' => 'guess-'.$i]);
            $response->assertStatus(302);
        }

        $this->post('/id/p/brute-target', ['password' => 'guess-final'])
            ->assertStatus(429);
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

