<?php

namespace Tests\Feature;

use App\Models\BroadcastAnnouncement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BroadcastAnnouncementExpiryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'admin_platform',
            'email_verified_at' => now(),
        ]);

        $this->seller = User::factory()->create([
            'role' => 'seller',
            'email_verified_at' => now(),
        ]);
    }

    public function test_admin_can_create_announcement_with_expiry(): void
    {
        $expiresAt = now()->addDay()->startOfMinute();

        $response = $this->actingAs($this->admin)
            ->from(route('platform-admin.settings.announcements'))
            ->post(route('platform-admin.settings.broadcast.store'), [
                'title' => 'Pengumuman Berjadwal',
                'message' => 'Pengumuman ini akan kedaluwarsa besok.',
                'type' => 'info',
                'expires_at' => $expiresAt->format('Y-m-d\TH:i'),
            ]);

        $response->assertRedirect(route('platform-admin.settings.announcements'));
        $response->assertSessionHas('success');

        $announcement = BroadcastAnnouncement::where('title', 'Pengumuman Berjadwal')->firstOrFail();
        $this->assertTrue($announcement->expires_at->equalTo($expiresAt));
    }

    public function test_admin_settings_page_has_expiry_field(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('platform-admin.settings.announcements'));

        $response->assertOk();
        $response->assertSee('name="expires_at"', false);
        $response->assertSee(__('platform.announcement_expires_at'));
    }

    public function test_admin_cannot_create_announcement_with_past_expiry(): void
    {
        $response = $this->actingAs($this->admin)
            ->from(route('platform-admin.settings.announcements'))
            ->post(route('platform-admin.settings.broadcast.store'), [
                'title' => 'Pengumuman Kedaluwarsa',
                'message' => 'Tanggal berakhir sudah lewat.',
                'type' => 'warning',
                'expires_at' => now()->subMinute()->format('Y-m-d\TH:i'),
            ]);

        $response->assertRedirect(route('platform-admin.settings.announcements'));
        $response->assertSessionHasErrors(['expires_at']);
        $this->assertDatabaseMissing('broadcast_announcements', [
            'title' => 'Pengumuman Kedaluwarsa',
        ]);
    }

    public function test_dashboard_only_shows_currently_active_announcements(): void
    {
        $this->createAnnouncement('Pengumuman Aktif', now()->addDay());
        $this->createAnnouncement('Pengumuman Tanpa Batas', null);
        $this->createAnnouncement('Pengumuman Kedaluwarsa', now()->subMinute());

        $response = $this->actingAs($this->seller)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Pengumuman Aktif');
        $response->assertSee('Pengumuman Tanpa Batas');
        $response->assertDontSee('Pengumuman Kedaluwarsa');
    }

    public function test_notification_feed_only_includes_currently_active_announcements(): void
    {
        $this->createAnnouncement('Notifikasi Aktif', now()->addDay());
        $this->createAnnouncement('Notifikasi Kedaluwarsa', now()->subMinute());

        $response = $this->actingAs($this->seller)->getJson(route('admin.notifications'));

        $response->assertOk();
        $notifications = collect($response->json('notifications'));

        $this->assertTrue($notifications->contains('title', 'Notifikasi Aktif'));
        $this->assertFalse($notifications->contains('title', 'Notifikasi Kedaluwarsa'));
    }

    private function createAnnouncement(string $title, ?\Carbon\CarbonInterface $expiresAt): void
    {
        BroadcastAnnouncement::create([
            'admin_id' => $this->admin->id,
            'title' => $title,
            'message' => 'Pesan pengumuman untuk pengujian.',
            'type' => 'info',
            'target_role' => 'all_sellers',
            'is_active' => true,
            'expires_at' => $expiresAt,
            'send_email' => false,
        ]);
    }
}
