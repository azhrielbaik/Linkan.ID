<?php

namespace Tests\Feature;

use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\User;
use App\Services\AdminSeller\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DigitalProductPhase2StockModalTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->seller = User::factory()->create(['role' => 'admin_seller']);
    }

    private function makeProduct(array $overrides = []): DigitalProduct
    {
        return DigitalProduct::create(array_merge([
            'user_id' => $this->seller->id,
            'title' => 'Produk Stok Test',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'has_quantity_limit' => true,
            'quantity' => 10,
            'is_active' => true,
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/item',
            'button_text' => 'Beli Sekarang',
        ], $overrides));
    }

    public function test_adjust_stock_add_subtract_and_set_modes_return_structured_json(): void
    {
        $product = $this->makeProduct(['quantity' => 10]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'add',
                'amount' => 5,
                'reason' => 'Restock pagi',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'product_id' => $product->id,
                'has_quantity_limit' => true,
                'stock_before' => 10,
                'stock_after' => 15,
                'delta' => 5,
                'mode' => 'add',
                'status' => 'in_stock',
                'label' => 'Stok: 15 pcs',
                'restocked_from_zero' => false,
            ]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'subtract',
                'amount' => 12,
            ])
            ->assertOk()
            ->assertJson([
                'stock_before' => 15,
                'stock_after' => 3,
                'delta' => -12,
                'status' => 'low_stock',
                'label' => 'Menipis: 3 pcs',
            ]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'set',
                'amount' => 20,
            ])
            ->assertOk()
            ->assertJson([
                'stock_before' => 3,
                'stock_after' => 20,
                'delta' => 17,
                'mode' => 'set',
                'status' => 'in_stock',
            ]);
    }

    public function test_adjust_stock_rejects_underflow_and_overflow_with_422(): void
    {
        $product = $this->makeProduct(['quantity' => 4]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'subtract',
                'amount' => 5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'add',
                'amount' => 10000000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        $product->refresh();
        $this->assertSame(4, $product->quantity);
    }

    public function test_adjust_stock_restock_from_zero_clears_oos_notification_read(): void
    {
        $product = $this->makeProduct(['quantity' => 0]);

        DB::table('notification_reads')->insert([
            'user_id' => $this->seller->id,
            'notification_key' => 'oos_'.$product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'add',
                'amount' => 7,
            ])
            ->assertOk()
            ->assertJson([
                'restocked_from_zero' => true,
                'stock_before' => 0,
                'stock_after' => 7,
            ]);

        $this->assertDatabaseMissing('notification_reads', [
            'user_id' => $this->seller->id,
            'notification_key' => 'oos_'.$product->id,
        ]);
    }

    public function test_adjust_stock_toggles_limited_and_unlimited(): void
    {
        $product = $this->makeProduct(['has_quantity_limit' => true, 'quantity' => 5]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 0,
            ])
            ->assertOk()
            ->assertJson([
                'has_quantity_limit' => false,
                'stock_after' => null,
                'status' => 'unlimited',
                'label' => '∞ Tak Terbatas',
            ]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'set',
                'amount' => 12,
            ])
            ->assertOk()
            ->assertJson([
                'has_quantity_limit' => true,
                'stock_after' => 12,
                'status' => 'in_stock',
                'label' => 'Stok: 12 pcs',
            ]);
    }

    public function test_adjust_stock_blocks_other_users_with_404(): void
    {
        $otherSeller = User::factory()->create(['role' => 'admin_seller']);
        $product = $this->makeProduct(['quantity' => 10]);

        $this->actingAs($otherSeller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => 1,
                'mode' => 'subtract',
                'amount' => 5,
            ])
            ->assertStatus(404);

        $product->refresh();
        $this->assertSame(10, $product->quantity);
    }

    public function test_microsite_index_includes_stock_and_microsite_count_in_existing_products(): void
    {
        $product = $this->makeProduct(['quantity' => 0]);

        $msA = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'MS A',
            'alias' => 'ms-a',
            'blocks_order' => 'profile,digitalproduct_'.$product->id,
        ]);
        Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'MS B',
            'alias' => 'ms-b',
            'blocks_order' => 'profile,digitalproduct_'.$product->id,
        ]);

        $response = $this->actingAs($this->seller)->get(route('admin.microsites.index', [
            'mode' => 'edit',
            'id' => $msA->id,
        ]));

        $response->assertOk();
        $existing = collect($response->viewData('existingProducts'))->firstWhere('id', $product->id);
        $this->assertNotNull($existing);
        $this->assertTrue($existing['has_quantity_limit']);
        $this->assertSame(0, $existing['quantity']);
        $this->assertSame(2, $existing['microsite_count']);
    }

    public function test_dashboard_out_of_stock_notification_includes_adjust_stock_deeplink(): void
    {
        $product = $this->makeProduct(['quantity' => 0]);

        $ms = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Toko Utama',
            'alias' => 'toko-utama',
            'blocks_order' => 'profile,digitalproduct_'.$product->id,
        ]);

        $data = app(DashboardService::class)->fetchSellerNotificationsData($this->seller);
        $oos = collect($data['notifications'])->firstWhere('id', 'oos_'.$product->id);

        $this->assertNotNull($oos);
        $this->assertStringContainsString('adjust_stock='.$product->id, $oos['url']);
        $this->assertStringContainsString('id='.$ms->id, $oos['url']);
    }

    public function test_store_dashboard_and_detail_render_adjust_stock_button_and_filter_chips(): void
    {
        $product = $this->makeProduct(['title' => 'Ebook UX', 'quantity' => 3]);

        $appearance = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Etalase Satu',
            'alias' => 'etalase-satu',
            'blocks_order' => 'profile,digitalproduct_'.$product->id,
        ]);

        $this->actingAs($this->seller)->get(route('admin.digital-products.index'))
            ->assertOk()
            ->assertSee('Stok Menipis (1–5)')
            ->assertSee('Belum Dipasang')
            ->assertSee('1 microsite')
            ->assertDontSee('btn-adjust-stock-quick', false)
            ->assertSee('id="stockAdjustModal"', false);

        $this->actingAs($this->seller)->get(route('admin.digital-products.show', $product->id))
            ->assertOk()
            ->assertSee('Atur Stok')
            ->assertSee('data-stock-adjust-id="'.$product->id.'"', false)
            ->assertSee('Dipasang di Microsite (1)')
            ->assertSee('Etalase Satu')
            ->assertSee('id="stockAdjustModal"', false);
    }

    public function test_store_dashboard_delete_button_uses_microsite_style_modal(): void
    {
        $this->makeProduct(['title' => 'Produk Uji Hapus']);

        $this->actingAs($this->seller)->get(route('admin.digital-products.index'))
            ->assertOk()
            ->assertSee('id="storeDeleteConfirmModal"', false)
            ->assertSee('custom-confirm-modal-overlay', false)
            ->assertSee('js-delete-store-product', false)
            ->assertSee('data-delete-product-form', false)
            ->assertDontSee('onsubmit="return confirm', false);
    }
}
