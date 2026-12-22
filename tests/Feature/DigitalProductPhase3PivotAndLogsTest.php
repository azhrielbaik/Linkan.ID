<?php

namespace Tests\Feature;

use App\Jobs\SendDigitalProductEmailJob;
use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\ProductStockLog;
use App\Models\User;
use App\Services\AdminSeller\MicrositeElementManager;
use App\Services\AppearanceService;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DigitalProductPhase3PivotAndLogsTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create();
    }

    private function makeProduct(array $overrides = []): DigitalProduct
    {
        return DigitalProduct::create(array_merge([
            'user_id' => $this->seller->id,
            'title' => 'Produk Fase 3',
            'description' => 'Deskripsi uji fase 3',
            'pricing_type' => 'fixed',
            'price' => 25000,
            'has_quantity_limit' => true,
            'quantity' => 10,
            'is_active' => true,
            'verification_status' => 'approved',
            'platform_type' => 'link',
            'platform_url' => 'https://example.com/item',
            'deliverable_type' => 'link',
            'deliverable_url' => 'https://example.com/item',
            'button_text' => 'Beli Sekarang',
        ], $overrides));
    }

    private function makeAppearance(string $alias, string $blocksOrder = 'profile', ?User $owner = null): Appearance
    {
        return Appearance::create([
            'user_id' => ($owner ?? $this->seller)->id,
            'name' => 'Microsite '.$alias,
            'title' => 'Microsite '.$alias,
            'alias' => $alias,
            'blocks_order' => $blocksOrder,
            'is_active' => true,
        ]);
    }

    public function test_stock_logs_record_add_subtract_set_and_unlimited_transitions(): void
    {
        $product = $this->makeProduct(['quantity' => 10]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => true,
                'mode' => 'add',
                'amount' => 5,
                'reason' => 'Restok gudang',
            ])
            ->assertOk();

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => true,
                'mode' => 'subtract',
                'amount' => 3,
                'reason' => 'Koreksi rusak',
            ])
            ->assertOk();

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => true,
                'mode' => 'set',
                'amount' => 20,
                'reason' => 'Opname bulanan',
            ])
            ->assertOk();

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.adjust-stock', $product->id), [
                'has_quantity_limit' => false,
                'reason' => 'Jadikan tanpa batas',
            ])
            ->assertOk();

        $logs = ProductStockLog::where('product_id', $product->id)->orderBy('id')->get();
        $this->assertCount(4, $logs);

        $this->assertSame('increment', $logs[0]->type);
        $this->assertSame(5, $logs[0]->delta);
        $this->assertSame(10, $logs[0]->before_qty);
        $this->assertSame(15, $logs[0]->after_qty);
        $this->assertSame($this->seller->id, $logs[0]->actor_id);
        $this->assertSame('Restok gudang', $logs[0]->reason);

        $this->assertSame('decrement', $logs[1]->type);
        $this->assertSame(-3, $logs[1]->delta);
        $this->assertSame(15, $logs[1]->before_qty);
        $this->assertSame(12, $logs[1]->after_qty);

        $this->assertSame('set', $logs[2]->type);
        $this->assertSame(8, $logs[2]->delta);
        $this->assertSame(12, $logs[2]->before_qty);
        $this->assertSame(20, $logs[2]->after_qty);

        $this->assertSame('set', $logs[3]->type);
        $this->assertSame(0, $logs[3]->delta);
        $this->assertSame(20, $logs[3]->before_qty);
        $this->assertNull($logs[3]->after_qty);
    }

    public function test_stock_log_records_sale_from_checkout_transaction(): void
    {
        Queue::fake();

        $product = $this->makeProduct([
            'price' => 0,
            'quantity' => 5,
        ]);

        $checkoutService = app(CheckoutService::class);
        $checkoutService->storeTransaction([
            'order_id' => 'ORDER-FREE-001',
            'transaction_status' => 'settlement',
            'product_id' => $product->id,
            'buyer_email' => 'buyer@example.com',
            'buyer_name' => 'Pembeli Uji',
            'qty' => 2,
            'total_price' => 0,
        ]);

        Queue::assertPushed(SendDigitalProductEmailJob::class);

        $this->assertSame(3, $product->fresh()->quantity);
        $this->assertDatabaseHas('product_stock_logs', [
            'product_id' => $product->id,
            'actor_id' => null,
            'type' => ProductStockLog::TYPE_SALE,
            'delta' => -2,
            'before_qty' => 5,
            'after_qty' => 3,
            'reference_id' => 'ORDER-FREE-001',
        ]);
    }

    public function test_digital_product_visibility_toggle_is_isolated_per_microsite(): void
    {
        $product = $this->makeProduct(['is_active' => true]);
        $micrositeA = $this->makeAppearance('toko-a', 'profile,digitalproduct_'.$product->id);
        $micrositeB = $this->makeAppearance('toko-b', 'profile,digitalproduct_'.$product->id);

        $response = $this->actingAs($this->seller)->postJson('/admin/elements/toggle-visibility', [
            'element_type' => 'digitalproduct',
            'element_id' => $product->id,
            'appearance_id' => $micrositeA->id,
            'is_active' => false,
        ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'scope' => 'local',
            'is_visible' => false,
        ]);

        // Master product remains globally active
        $this->assertTrue((bool) $product->fresh()->is_active);

        // Pivot rows reflect local visibility
        $this->assertDatabaseHas('appearance_product', [
            'appearance_id' => $micrositeA->id,
            'digital_product_id' => $product->id,
            'is_visible' => 0,
        ]);
        $this->assertDatabaseHas('appearance_product', [
            'appearance_id' => $micrositeB->id,
            'digital_product_id' => $product->id,
            'is_visible' => 1,
        ]);

        // Public render hides product only on Microsite A
        $appearanceService = app(AppearanceService::class);
        $blocksA = $appearanceService->getSortedBlocksForPublic($micrositeA->fresh(), $this->seller);
        $blocksB = $appearanceService->getSortedBlocksForPublic($micrositeB->fresh(), $this->seller);

        $productIdsA = collect($blocksA)->where('type', 'digitalproduct')->pluck('data.id')->all();
        $productIdsB = collect($blocksB)->where('type', 'digitalproduct')->pluck('data.id')->all();

        $this->assertNotContains($product->id, $productIdsA);
        $this->assertContains($product->id, $productIdsB);
    }

    public function test_unauthorized_user_cannot_toggle_digital_product_visibility(): void
    {
        $otherUser = User::factory()->create();
        $product = $this->makeProduct();
        $microsite = $this->makeAppearance('toko-owner', 'profile,digitalproduct_'.$product->id);

        $this->actingAs($otherUser)
            ->postJson('/admin/elements/toggle-visibility', [
                'element_type' => 'digitalproduct',
                'element_id' => $product->id,
                'appearance_id' => $microsite->id,
                'is_active' => false,
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('appearance_product', [
            'appearance_id' => $microsite->id,
            'digital_product_id' => $product->id,
            'is_visible' => 1,
        ]);
    }

    public function test_backfill_migration_is_idempotent_and_skips_orphan_ids(): void
    {
        $product = $this->makeProduct();

        // Bypass Eloquent events to simulate legacy DB rows before pivot existed
        $appearanceId = DB::table('appearances')->insertGetId([
            'user_id' => $this->seller->id,
            'name' => 'Legacy Site',
            'title' => 'Legacy Site',
            'alias' => 'legacy-site',
            'blocks_order' => 'profile,digitalproduct_'.$product->id.',digitalproduct_99999,digitalproduct_abc,digitalproduct_'.$product->id,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_22_140100_create_appearance_product_table.php');
        $migration::backfillFromBlocksOrder();
        // Run twice to verify idempotency
        $migration::backfillFromBlocksOrder();

        $rows = DB::table('appearance_product')
            ->where('appearance_id', $appearanceId)
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame($product->id, (int) $rows[0]->digital_product_id);
        $this->assertSame(1, (int) $rows[0]->is_visible);
    }

    public function test_detaching_product_from_microsite_removes_pivot_without_deleting_master(): void
    {
        $product = $this->makeProduct();
        $microsite = $this->makeAppearance('toko-detach', 'profile,digitalproduct_'.$product->id);

        $manager = app(MicrositeElementManager::class);
        $this->assertTrue($manager->destroy('digitalproduct', $product->id, $this->seller->id, $microsite->id));

        $this->assertDatabaseHas('digital_products', ['id' => $product->id, 'deleted_at' => null]);
        $this->assertDatabaseMissing('appearance_product', [
            'appearance_id' => $microsite->id,
            'digital_product_id' => $product->id,
        ]);
    }

    public function test_unlink_endpoint_works_with_localized_route_and_preserves_master_product(): void
    {
        $product = $this->makeProduct();
        $microsite = $this->makeAppearance('toko-unlink-http', 'profile,digitalproduct_'.$product->id);

        $this->actingAs($this->seller)
            ->deleteJson(route('admin.elements.digital-product.destroy', ['id' => $product->id]).'?appearance_id='.$microsite->id, [
                'appearance_id' => $microsite->id,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('digital_products', ['id' => $product->id, 'deleted_at' => null]);
        $this->assertDatabaseMissing('appearance_product', [
            'appearance_id' => $microsite->id,
            'digital_product_id' => $product->id,
        ]);
        $this->assertStringNotContainsString('digitalproduct_'.$product->id, (string) $microsite->fresh()->blocks_order);
    }

    public function test_available_products_endpoint_reflects_live_unlink_without_refresh(): void
    {
        $product = $this->makeProduct(['title' => 'Ebook Live Sync']);
        $microsite = $this->makeAppearance('toko-live-sync', 'profile,digitalproduct_'.$product->id);

        $before = $this->actingAs($this->seller)
            ->getJson(route('admin.elements.digital-product.available', ['appearance_id' => $microsite->id]))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertContains($product->id, $before->json('pinned_ids'));
        $beforeProduct = collect($before->json('products'))->firstWhere('id', $product->id);
        $this->assertSame(1, $beforeProduct['microsite_count']);

        $this->actingAs($this->seller)
            ->deleteJson(route('admin.elements.digital-product.destroy', ['id' => $product->id]).'?appearance_id='.$microsite->id)
            ->assertOk();

        $after = $this->actingAs($this->seller)
            ->getJson(route('admin.elements.digital-product.available', ['appearance_id' => $microsite->id]))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertNotContains($product->id, $after->json('pinned_ids'));
        $afterProduct = collect($after->json('products'))->firstWhere('id', $product->id);
        $this->assertSame(0, $afterProduct['microsite_count']);

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->getJson(route('admin.elements.digital-product.available', ['appearance_id' => $microsite->id]))
            ->assertNotFound();
    }

    public function test_show_page_renders_stock_logs_tab_and_unattached_filter_works(): void
    {
        $attached = $this->makeProduct(['title' => 'Produk Terpasang']);
        $unattached = $this->makeProduct(['title' => 'Produk Belum Dipasang']);
        $this->makeAppearance('toko-pivot', 'profile,digitalproduct_'.$attached->id);

        ProductStockLog::create([
            'product_id' => $attached->id,
            'actor_id' => $this->seller->id,
            'type' => ProductStockLog::TYPE_INCREMENT,
            'delta' => 7,
            'before_qty' => 10,
            'after_qty' => 17,
            'reason' => 'Catatan audit uji',
            'created_at' => now(),
        ]);

        $this->actingAs($this->seller)
            ->get(route('admin.digital-products.show', $attached->id))
            ->assertOk()
            ->assertSee('Riwayat Stok (1)')
            ->assertSee('Catatan audit uji')
            ->assertSee($this->seller->name);

        $this->actingAs($this->seller)
            ->get(route('admin.digital-products.index', ['filter' => 'unattached']))
            ->assertOk()
            ->assertSee('Produk Belum Dipasang')
            ->assertDontSee('Produk Terpasang');
    }
}
