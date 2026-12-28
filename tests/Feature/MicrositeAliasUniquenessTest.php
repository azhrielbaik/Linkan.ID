<?php

namespace Tests\Feature;

use App\Models\Appearance;
use App\Models\Shortlink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MicrositeAliasUniquenessTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['username' => 'owner1']);
        $this->otherUser = User::factory()->create(['username' => 'owner2']);
    }

    public function test_check_alias_returns_available_for_unused_alias(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson(route('admin.microsites.check-alias', ['alias' => 'toko-baru']));

        $response->assertOk()
            ->assertJson([
                'available' => true,
                'alias' => 'toko-baru',
            ]);
    }

    public function test_check_alias_returns_unavailable_for_existing_alias_case_insensitive(): void
    {
        Appearance::create([
            'user_id' => $this->otherUser->id,
            'name' => 'Toko Keren',
            'alias' => 'tokokeren',
            'blocks_order' => 'profile',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson(route('admin.microsites.check-alias', ['alias' => 'TokoKeren']));

        $response->assertOk()
            ->assertJson([
                'available' => false,
                'alias' => 'tokokeren',
            ]);
    }

    public function test_check_alias_returns_unavailable_for_existing_shortlink_or_reserved_slug(): void
    {
        Shortlink::create([
            'user_id' => $this->otherUser->id,
            'slug' => 'promo123',
            'destination' => 'https://example.com',
        ]);

        $this->actingAs($this->user)
            ->getJson(route('admin.microsites.check-alias', ['alias' => 'promo123']))
            ->assertOk()
            ->assertJson(['available' => false]);

        $this->actingAs($this->user)
            ->getJson(route('admin.microsites.check-alias', ['alias' => 'admin']))
            ->assertOk()
            ->assertJson(['available' => false]);
    }

    public function test_store_blocks_duplicate_microsite_alias_case_insensitive(): void
    {
        Appearance::create([
            'user_id' => $this->otherUser->id,
            'name' => 'Toko Lama',
            'alias' => 'tokolama',
            'blocks_order' => 'profile',
        ]);

        $response = $this->actingAs($this->user)
            ->from(route('admin.microsites.index', ['mode' => 'gallery']))
            ->post(route('admin.microsites.store'), [
                'title' => 'Toko Duplikat',
                'alias' => 'TokoLama',
                'purpose' => 'marketing',
                'bio' => 'Deskripsi toko',
            ]);

        $response->assertRedirect(route('admin.microsites.index', ['mode' => 'gallery']))
            ->assertSessionHasErrors(['alias']);

        $this->assertSame(1, Appearance::whereRaw('LOWER(alias) = ?', ['tokolama'])->count());
    }

    public function test_store_succeeds_for_unique_alias_and_normalizes_to_lowercase(): void
    {
        $response = $this->actingAs($this->user)
            ->post(route('admin.microsites.store'), [
                'title' => 'Toko Unik',
                'alias' => 'TokoUnik',
                'purpose' => 'portofolio',
                'bio' => 'Portfolio saya',
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('appearances', [
            'user_id' => $this->user->id,
            'title' => 'Toko Unik',
            'alias' => 'tokounik',
        ]);
    }

    public function test_create_modal_starts_with_empty_title_and_alias_inputs(): void
    {
        $user = User::factory()->create([
            'username' => 'darsonouser',
            'name' => 'Darsono Wibowo',
        ]);

        $this->actingAs($user)
            ->get(route('admin.microsites.index', ['mode' => 'gallery']))
            ->assertOk()
            ->assertSee('id="micrositeNameInput"', false)
            ->assertSee('id="micrositeAliasInput"', false)
            ->assertDontSee('value="Darsono Wibowo"', false);
    }
}
