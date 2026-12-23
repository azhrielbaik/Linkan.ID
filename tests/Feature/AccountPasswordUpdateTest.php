<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountPasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_password_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPass123'),
        ]);

        $this->actingAs($user)
            ->from(route('admin.account'))
            ->post(route('admin.account.password'), [
                'current_password' => 'WrongPass123',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect(route('admin.account'))
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('CurrentPass123', $user->fresh()->password));
    }

    public function test_update_password_succeeds_with_valid_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPass123'),
        ]);

        $this->actingAs($user)
            ->post(route('admin.account.password'), [
                'current_password' => 'CurrentPass123',
                'password' => 'NewPassword123',
                'password_confirmation' => 'NewPassword123',
            ])
            ->assertRedirect(route('admin.account'))
            ->assertSessionHas('success', 'Password berhasil diperbarui.');

        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
    }

    public function test_verify_current_password_endpoint_checks_password_and_ui_hides_new_fields_initially(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CurrentPass123'),
        ]);

        $this->actingAs($user)
            ->postJson(route('admin.account.password.verify'), [
                'current_password' => 'WrongPass123',
            ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Password saat ini tidak sesuai.',
            ]);

        $this->actingAs($user)
            ->postJson(route('admin.account.password.verify'), [
                'current_password' => 'CurrentPass123',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        $this->actingAs($user)
            ->get(route('admin.account'))
            ->assertOk()
            ->assertSee('id="new-password-fields-wrapper" class="space-y-4 hidden"', false)
            ->assertSee('Verifikasi Password');
    }
}
