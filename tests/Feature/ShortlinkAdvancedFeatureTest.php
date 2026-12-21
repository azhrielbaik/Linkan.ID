<?php

namespace Tests\Feature;

use App\Models\Shortlink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ShortlinkAdvancedFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_update_shortlink_slug_password_and_expiry()
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'old-slug',
            'destination' => 'https://example.com',
        ]);

        $response = $this->actingAs($user)->put(route('admin.shortlinks.update', $shortlink), [
            'slug' => 'new-slug',
            'password' => 'secret123',
            'expires_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $shortlink->refresh();
        $this->assertEquals('new-slug', $shortlink->slug);
        $this->assertNotEquals('secret123', $shortlink->password);
        $this->assertTrue(Hash::check('secret123', $shortlink->password));
        $this->assertNotNull($shortlink->expires_at);
    }

    public function test_expired_shortlink_returns_410()
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'expired-link',
            'destination' => 'https://example.com',
            'password' => 'secret123',
            'expires_at' => now()->subDay(),
        ]);

        $response = $this->get('/expired-link');
        $response->assertStatus(410);
        $response->assertSee('Tautan Kadaluwarsa');
        $response->assertSee('Linkan.id/expired-link');

        $passwordPage = $this->get('/id/p/expired-link');
        $passwordPage->assertStatus(410);
        $passwordPage->assertSee('Tautan Kadaluwarsa');

        $verifyResponse = $this->post('/id/p/expired-link', ['password' => 'secret123']);
        $verifyResponse->assertStatus(410);
        $verifyResponse->assertSee('Tautan Kadaluwarsa');
    }

    public function test_password_protected_shortlink_redirects_to_form()
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'locked-link',
            'destination' => 'https://example.com',
            'password' => 'secret123',
        ]);

        $response = $this->get('/locked-link');
        $response->assertRedirect(route('shortlink.password.form', 'locked-link'));
    }

    public function test_can_unlock_password_protected_shortlink()
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'slug' => 'locked-link-2',
            'destination' => 'https://example.com',
            'password' => 'secret123',
        ]);

        $response = $this->post(route('shortlink.password.verify', 'locked-link-2'), [
            'password' => 'secret123',
        ]);

        $response->assertRedirect('/locked-link-2');
        $this->assertTrue(session()->has('unlocked_shortlink_'.$shortlink->id));

        // After unlocking, hitting the link directly should redirect to destination
        $redirectResponse = $this->get('/locked-link-2');
        $redirectResponse->assertRedirect('https://example.com');
    }

    public function test_index_renders_localized_relative_update_url_and_can_update_title_password_expiry(): void
    {
        $user = User::factory()->create();
        $shortlink = Shortlink::create([
            'user_id' => $user->id,
            'title' => 'Judul Lama',
            'slug' => 'edit-url-test',
            'destination' => 'https://example.com',
        ]);

        $indexResponse = $this->actingAs($user)->get('/id/admin/shortlinks');
        $indexResponse->assertOk();
        $indexResponse->assertSee('updateBase: "/id/admin/shortlinks"', false);
        $indexResponse->assertSee('data-update-url-template="/id/admin/shortlinks/__ID__"', false);
        $indexResponse->assertSee('data-turbo="false"', false);

        $expiry = now()->addDays(3)->format('Y-m-d\TH:i');
        $updateUrl = str_replace('__ID__', (string) $shortlink->id, '/id/admin/shortlinks/__ID__');

        $updateResponse = $this->actingAs($user)->put($updateUrl, [
            'title' => 'Judul Baru',
            'slug' => 'edit-url-test',
            'password' => 'rahasia123',
            'expires_at' => $expiry,
        ]);

        $updateResponse->assertRedirect();
        $updateResponse->assertSessionHas('success');

        $shortlink->refresh();
        $this->assertSame('Judul Baru', $shortlink->title);
        $this->assertNotSame('rahasia123', $shortlink->password);
        $this->assertTrue(Hash::check('rahasia123', $shortlink->password));
        $this->assertSame($expiry, $shortlink->expires_at?->format('Y-m-d\TH:i'));
    }
}
