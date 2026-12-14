<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RbacPlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_management_excludes_all_platform_roles_from_lists_counts_and_suggestions(): void
    {
        \App\Models\Role::create([
            'name' => 'admin_custom',
            'label' => 'Custom Admin',
            'is_platform' => true,
        ]);
        foreach (\App\Models\Role::platformAdminNames() as $role) {
            User::factory()->create(['role' => $role, 'name' => 'Matching Admin']);
            User::factory()->create([
                'role' => $role,
                'name' => 'Matching Suspended Admin',
                'suspended_at' => now(),
                'suspended_until' => null,
            ]);
        }
        $active = User::factory()->create(['role' => 'admin_seller', 'name' => 'Matching Seller']);
        $suspended = User::factory()->create([
            'role' => 'admin_seller',
            'name' => 'Matching Suspended Seller',
            'suspended_at' => now(),
            'suspended_until' => null,
        ]);
        $service = app(\App\Services\PlatformAdmin\UserSuspensionService::class);

        foreach (['all' => [$active->id, $suspended->id], 'active' => [$active->id], 'suspended' => [$suspended->id]] as $filter => $ids) {
            $data = $service->getUsersList('Matching', $filter, null, null, null);
            $this->assertEqualsCanonicalizing($ids, $data['users']->pluck('id')->all());
            $this->assertSame(count($ids), $data['users']->total());
            $this->assertSame(2, $data['totalUsers']);
            $this->assertSame(1, $data['totalActive']);
            $this->assertSame(1, $data['totalSuspended']);
        }

        $this->assertEqualsCanonicalizing(
            [$active->name, $suspended->name],
            array_column($service->getSuggestions('Matching'), 'value')
        );
        $this->assertSame([], $service->getSuggestions('Matching Admin'));
        $this->assertGreaterThan(0, User::whereIn('role', \App\Models\Role::platformAdminNames())->count());
    }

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
            ->assertSee('id="adminDetailModal"', false)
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

    public function test_super_admin_can_view_admin_detail(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        $response = $this->actingAs($superAdmin)
            ->getJson(route('platform-admin.admins.show', $contentAdmin->id));

        $response->assertOk()
            ->assertJsonPath('admin.name', $contentAdmin->name)
            ->assertJsonPath('admin.role_label', 'Admin Konten')
            ->assertJsonPath('admin.is_active', true)
            ->assertJsonPath('admin.is_super_admin', false)
            ->assertJsonStructure([
                'admin' => [
                    'name',
                    'email',
                    'role_label',
                    'is_active',
                    'last_login',
                    'created_at',
                    'session_count',
                ],
                'activity_logs',
                'actions' => [
                    'status_url',
                    'reset_password_url',
                    'revoke_sessions_url',
                    'activity_url',
                ],
            ]);
    }

    public function test_super_admin_can_toggle_admin_status(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        $response = $this->actingAs($superAdmin)
            ->from(route('platform-admin.admins.show', $contentAdmin->id))
            ->post(route('platform-admin.admins.status', $contentAdmin->id), [
                'admin_password' => 'password',
            ]);

        $response->assertRedirect(route('platform-admin.admins.show', $contentAdmin->id));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('users', [
            'id' => $contentAdmin->id,
            'platform_admin_is_active' => false,
        ]);
    }

    public function test_inactive_admin_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'inactive-admin@example.com',
            'password' => bcrypt('password123'),
            'role' => 'admin_content',
            'platform_admin_is_active' => false,
        ]);

        $response = $this->post('/login', [
            'email' => 'inactive-admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_super_admin_can_revoke_admin_sessions(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        DB::table('sessions')->insert([
            'id' => 'admin-session',
            'user_id' => $contentAdmin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $response = $this->actingAs($superAdmin)
            ->from(route('platform-admin.admins.show', $contentAdmin->id))
            ->post(route('platform-admin.admins.sessions.revoke', $contentAdmin->id), [
                'admin_password' => 'password',
            ]);

        $response->assertRedirect(route('platform-admin.admins.show', $contentAdmin->id));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('sessions', [
            'id' => 'admin-session',
        ]);
    }

    public function test_super_admin_can_request_admin_password_reset(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin_platform',
        ]);
        $contentAdmin = User::factory()->create([
            'role' => 'admin_content',
        ]);

        $response = $this->actingAs($superAdmin)
            ->from(route('platform-admin.admins.show', $contentAdmin->id))
            ->post(route('platform-admin.admins.reset-password', $contentAdmin->id), [
                'admin_password' => 'password',
            ]);

        $response->assertRedirect(route('platform-admin.admins.show', $contentAdmin->id));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('password_reset_requests', [
            'user_id' => $contentAdmin->id,
            'email' => $contentAdmin->email,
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
