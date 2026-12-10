<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacPlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
    }

    public function test_super_admin_can_access_all_separated_settings_pages(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('platform-admin.settings.finance'))
            ->assertOk();

        $this->actingAs($superAdmin)
            ->get(route('platform-admin.settings.announcements'))
            ->assertOk();

        $this->actingAs($superAdmin)
            ->get(route('platform-admin.settings.emergency.index'))
            ->assertOk();
    }

    public function test_content_admin_only_can_access_announcements_settings(): void
    {
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        $this->actingAs($contentAdmin)
            ->get(route('platform-admin.settings.announcements'))
            ->assertOk();

        $this->actingAs($contentAdmin)
            ->get(route('platform-admin.settings.finance'))
            ->assertForbidden();

        $this->actingAs($contentAdmin)
            ->get(route('platform-admin.settings.emergency.index'))
            ->assertForbidden();
    }

    public function test_finance_admin_only_can_access_finance_settings(): void
    {
        $financeAdmin = User::factory()->create([
            'role' => 'admin_finance',
        ]);

        $this->actingAs($financeAdmin)
            ->get(route('platform-admin.settings.finance'))
            ->assertOk();

        $this->actingAs($financeAdmin)
            ->get(route('platform-admin.settings.announcements'))
            ->assertForbidden();
    }

    public function test_settings_index_redirects_to_first_allowed_page(): void
    {
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        $this->actingAs($contentAdmin)
            ->get(route('platform-admin.settings.index'))
            ->assertRedirect(route('platform-admin.settings.announcements'));
    }

    public function test_content_admin_cannot_manage_payouts(): void
    {
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        $this->actingAs($contentAdmin)
            ->get(route('platform-admin.payouts.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_admin_management(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('platform-admin.admins.index'))
            ->assertOk()
            ->assertSee('id="adminVerificationModal"', false)
            ->assertSee('id="create_admin_password"', false)
            ->assertDontSee('id="super_admin_password"', false);
    }

    public function test_super_admin_can_create_role_specific_admin(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);

        $response = $this->actingAs($superAdmin)
            ->from(route('platform-admin.admins.index'))
            ->post(route('platform-admin.admins.store'), [
                'name' => 'Admin Konten Baru',
                'email' => 'admin-content@example.com',
                'password' => 'password123',
                'role' => 'admin_content',
                'admin_password' => 'password',
            ]);

        $response->assertRedirect(route('platform-admin.admins.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'email' => 'admin-content@example.com',
            'role' => 'admin_content',
        ]);
    }

    public function test_super_admin_can_update_role_specific_admin(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        $response = $this->actingAs($superAdmin)
            ->from(route('platform-admin.admins.index'))
            ->post(route('platform-admin.admins.role.update', $contentAdmin->id), [
                'role' => 'admin_support',
                'admin_password' => 'password',
            ]);

        $response->assertRedirect(route('platform-admin.admins.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $contentAdmin->id,
            'role' => 'admin_support',
        ]);
    }

    public function test_role_specific_admin_login_redirects_to_allowed_home(): void
    {
        User::factory()->create([
            'email' => 'content-admin@example.com',
            'password' => bcrypt('password123'),
            'role' => 'admin_content',
        ]);

        $response = $this->post('/login', [
            'email' => 'content-admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('platform-admin.settings.announcements'));
    }
}
