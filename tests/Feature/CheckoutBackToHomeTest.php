<?php

namespace Tests\Feature;

use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutBackToHomeTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private DigitalProduct $product;

    private Appearance $micrositeA;

    private Appearance $micrositeB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create(['username' => 'seller-main']);

        $this->product = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Produk Bersama',
            'description' => 'Dijual di dua microsite',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'has_quantity_limit' => true,
            'quantity' => 10,
            'is_active' => true,
            'verification_status' => 'approved',
            'platform_type' => 'link',
            'platform_url' => 'https://example.com/item',
            'deliverable_type' => 'link',
            'deliverable_url' => 'https://example.com/item',
            'button_text' => 'Beli Sekarang',
        ]);

        // Microsite A dibuat lebih dulu di DB sehingga sebelumnya selalu menang
        $this->micrositeA = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Microsite A',
            'title' => 'Microsite A',
            'alias' => 'microsite-a',
            'blocks_order' => 'profile,digitalproduct_'.$this->product->id,
            'is_active' => true,
        ]);

        $this->micrositeB = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Microsite B',
            'title' => 'Microsite B',
            'alias' => 'microsite-b',
            'blocks_order' => 'profile,digitalproduct_'.$this->product->id,
            'is_active' => true,
        ]);
    }

    public function test_back_to_home_returns_to_origin_microsite_via_query_param(): void
    {
        $response = $this->get(route('checkout.success', [
            'id' => $this->product->id,
            'order_id' => 'ORDER-TEST-B',
            'from' => $this->micrositeB->alias,
        ]));

        $response->assertOk();
        $this->assertSame(
            route('public.profile', ['username' => $this->micrositeB->alias]),
            $response->viewData('micrositeUrl')
        );
    }

    public function test_back_to_home_uses_session_origin_when_query_param_missing(): void
    {
        $this->postJson(route('cart.updateQty'), [
            'product_id' => $this->product->id,
            'qty' => 1,
            'from' => $this->micrositeB->alias,
        ])->assertOk();

        $response = $this->get(route('checkout.success', [
            'id' => $this->product->id,
            'order_id' => 'ORDER-SESSION-B',
        ]));

        $response->assertOk();
        $this->assertSame(
            route('public.profile', ['username' => $this->micrositeB->alias]),
            $response->viewData('micrositeUrl')
        );
    }

    public function test_query_param_overrides_stale_session_for_multi_tab_safety(): void
    {
        $this->withSession(["cart.from.{$this->product->id}" => $this->micrositeB->alias])
            ->get(route('checkout.success', [
                'id' => $this->product->id,
                'order_id' => 'ORDER-TAB-A',
                'from' => $this->micrositeA->alias,
            ]))
            ->assertOk()
            ->assertViewHas('micrositeUrl', route('public.profile', ['username' => $this->micrositeA->alias]));
    }

    public function test_spoofed_or_unattached_from_alias_is_ignored_safely(): void
    {
        $otherSeller = User::factory()->create();
        Appearance::create([
            'user_id' => $otherSeller->id,
            'name' => 'Other Site',
            'title' => 'Other Site',
            'alias' => 'other-seller-site',
            'blocks_order' => 'profile',
            'is_active' => true,
        ]);

        // Unattached site belonging to same seller
        Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Empty Site',
            'title' => 'Empty Site',
            'alias' => 'empty-site',
            'blocks_order' => 'profile',
            'is_active' => true,
        ]);

        foreach (['https://evil.example', 'other-seller-site', 'empty-site'] as $badFrom) {
            $response = $this->get(route('checkout.success', [
                'id' => $this->product->id,
                'order_id' => 'ORDER-SAFE',
                'from' => $badFrom,
            ]));

            $response->assertOk();
            $this->assertSame(
                route('public.profile', ['username' => $this->micrositeA->alias]),
                $response->viewData('micrositeUrl')
            );
        }
    }

    public function test_public_microsite_passes_its_own_alias_to_checkout_trigger(): void
    {
        $this->get(route('public.profile', ['username' => $this->micrositeB->alias]))
            ->assertOk()
            ->assertSee($this->micrositeB->alias, false)
            ->assertSee('processDpCheckout(', false);
    }
}

