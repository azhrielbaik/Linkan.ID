<?php

namespace Tests\Feature;

use App\Enums\TransactionStatus;
use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MicrositeProductStockTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Appearance $appearance;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        Queue::fake();

        $this->seller = User::factory()->create([
            'username' => 'tokoseller',
        ]);

        $this->appearance = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Toko Seller',
            'alias' => 'tokoseller',
            'blocks_order' => 'profile',
        ]);
    }

    private function createProduct(array $overrides = []): DigitalProduct
    {
        return DigitalProduct::create(array_merge([
            'user_id' => $this->seller->id,
            'title' => 'Template Notion',
            'description' => 'Template produktivitas',
            'pricing_type' => 'fixed',
            'price' => 0,
            'has_quantity_limit' => true,
            'quantity' => 5,
            'quantity_min' => 1,
            'is_active' => true,
            'is_scheduled' => false,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/template',
            'platform_type' => 'other',
            'platform_url' => 'https://example.com/template',
            'button_text' => 'Beli Sekarang',
        ], $overrides));
    }

    public function test_edit_microsite_product_adds_and_subtracts_stock_qty(): void
    {
        $product = $this->createProduct(['quantity' => 5]);

        $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'quantity_min' => 1,
            'has_quantity_limit' => 1,
            'stock_adjustment_type' => 'add',
            'stock_adjustment_amount' => 7,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/template',
        ])->assertOk()->assertJson([
            'success' => true,
            'has_quantity_limit' => true,
            'quantity' => 12,
        ]);

        $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'quantity_min' => 1,
            'has_quantity_limit' => 1,
            'stock_adjustment_type' => 'subtract',
            'stock_adjustment_amount' => 4,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/template',
        ])->assertOk()->assertJson([
            'success' => true,
            'has_quantity_limit' => true,
            'quantity' => 8,
        ]);

        $this->assertDatabaseHas('digital_products', [
            'id' => $product->id,
            'has_quantity_limit' => true,
            'quantity' => 8,
        ]);
    }

    public function test_edit_microsite_product_ignores_tampered_direct_quantity_overwrite(): void
    {
        $product = $this->createProduct(['quantity' => 5]);

        $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'quantity_min' => 1,
            'has_quantity_limit' => 1,
            'quantity_max' => 99999,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/template',
        ])->assertOk()->assertJson([
            'success' => true,
            'quantity' => 5,
        ]);

        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_edit_microsite_product_blocks_subtracting_below_zero(): void
    {
        $product = $this->createProduct(['quantity' => 3]);

        $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'quantity_min' => 1,
            'has_quantity_limit' => 1,
            'stock_adjustment_type' => 'subtract',
            'stock_adjustment_amount' => 4,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/template',
        ])->assertStatus(422)->assertJsonValidationErrors(['stock_adjustment_amount']);

        $this->assertSame(3, $product->fresh()->quantity);
    }

    public function test_edit_microsite_product_rejects_non_digit_and_invalid_stock_adjustments(): void
    {
        $product = $this->createProduct(['quantity' => 5]);

        foreach (['+5', '-5', '10.5', '1e2', 'abc', '5 0', 1000001] as $invalidAmount) {
            $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
                'element_id' => $product->id,
                'title' => $product->title,
                'description' => $product->description,
                'pricing_type' => 'fixed',
                'price_fixed' => 50000,
                'quantity_min' => 1,
                'has_quantity_limit' => 1,
                'stock_adjustment_type' => 'add',
                'stock_adjustment_amount' => $invalidAmount,
                'deliverable_type' => 'other',
                'deliverable_url' => 'https://example.com/template',
            ])->assertStatus(422)->assertJsonValidationErrors(['stock_adjustment_amount']);
        }

        $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'quantity_min' => 1,
            'has_quantity_limit' => 1,
            'stock_adjustment_type' => 'set_negative',
            'stock_adjustment_amount' => 1,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/template',
        ])->assertStatus(422)->assertJsonValidationErrors(['stock_adjustment_type']);

        $this->assertSame(5, $product->fresh()->quantity);
    }

    public function test_edit_microsite_product_preserves_limit_when_subtracted_to_zero(): void
    {
        $product = $this->createProduct(['quantity' => 3]);

        $response = $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'pricing_type' => 'fixed',
            'price_fixed' => 25000,
            'quantity_min' => 1,
            'has_quantity_limit' => 1,
            'stock_adjustment_type' => 'subtract',
            'stock_adjustment_amount' => 3,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/template',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'has_quantity_limit' => true,
                'quantity' => 0,
            ]);

        $product->refresh();
        $this->assertTrue($product->hasStockLimit());
        $this->assertTrue($product->isOutOfStock());
        $this->assertSame(0, $product->quantity);
    }

    public function test_public_microsite_displays_remaining_stock_qty(): void
    {
        $product = $this->createProduct(['quantity' => 4]);
        $this->appearance->update(['blocks_order' => 'profile,digitalproduct_'.$product->id]);

        $response = $this->get('/id/linkan.id/'.$this->appearance->alias);

        $response->assertOk();
        $response->assertSee('Stok: 4');
        $response->assertSee('Sisa stok:');
        $response->assertSee('Akses Produk / Beli Sekarang');
        $response->assertDontSee('dp-btn-out-of-stock');
    }

    public function test_public_microsite_shows_disabled_out_of_stock_button_when_qty_is_zero(): void
    {
        $product = $this->createProduct(['quantity' => 0]);
        $this->appearance->update(['blocks_order' => 'profile,digitalproduct_'.$product->id]);

        $response = $this->get('/id/linkan.id/'.$this->appearance->alias);

        $response->assertOk();
        $response->assertSee('Stok Habis');
        $response->assertSee('dp-btn-out-of-stock');
        $response->assertSee('disabled', false);
        $response->assertDontSee('processDpCheckout(', false);
        $response->assertDontSee('Unlimited');
    }

    public function test_free_product_checkout_decrements_stock_and_blocks_when_exhausted(): void
    {
        $product = $this->createProduct(['price' => 0, 'quantity' => 2]);

        $response = $this->postJson(route('checkout', ['locale' => 'id', 'id' => $product->id]), [
            'name' => 'Pembeli Pertama',
            'email' => 'buyer1@example.com',
            'qty' => 2,
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $product->refresh();
        $this->assertSame(0, $product->quantity);
        $this->assertTrue($product->isOutOfStock());

        $secondResponse = $this->postJson(route('checkout', ['locale' => 'id', 'id' => $product->id]), [
            'name' => 'Pembeli Kedua',
            'email' => 'buyer2@example.com',
            'qty' => 1,
        ]);

        $secondResponse->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Stok produk sudah habis.',
            ]);
    }

    public function test_paid_webhook_decrements_stock_once_without_double_decrement(): void
    {
        $product = $this->createProduct(['price' => 50000, 'quantity' => 5]);

        Transaction::create([
            'order_id' => 'ORDER-STOCK-TEST',
            'product_id' => $product->id,
            'buyer_name' => 'Budi',
            'buyer_email' => 'budi@example.com',
            'qty' => 2,
            'total_price' => 100000,
            'status' => TransactionStatus::PENDING,
        ]);

        $service = new class extends CheckoutService
        {
            protected function fetchMidtransStatus(string $orderId): object
            {
                return (object) [
                    'order_id' => $orderId,
                    'transaction_status' => 'settlement',
                    'payment_type' => 'qris',
                ];
            }
        };

        $firstResult = $service->handleCallback(['order_id' => 'ORDER-STOCK-TEST']);
        $this->assertSame(200, $firstResult['status']);
        $this->assertSame(3, $product->fresh()->quantity);

        // Duplicate webhook must NOT decrement stock a second time
        $secondResult = $service->handleCallback(['order_id' => 'ORDER-STOCK-TEST']);
        $this->assertSame(200, $secondResult['status']);
        $this->assertSame(3, $product->fresh()->quantity);
    }

    public function test_update_qty_rejects_quantity_above_available_stock(): void
    {
        $product = $this->createProduct(['quantity' => 2]);

        $response = $this->postJson(route('cart.updateQty'), [
            'product_id' => $product->id,
            'qty' => 3,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'status' => 'error',
                'message' => 'Stok produk tidak mencukupi. Sisa stok: 2.',
            ]);
    }

    public function test_store_transaction_rejects_free_order_exceeding_stock(): void
    {
        $product = $this->createProduct(['price' => 0, 'quantity' => 1]);

        $response = $this->postJson(route('transaction.store'), [
            'order_id' => 'ORDER-OVER-STOCK',
            'transaction_status' => 'success',
            'product_id' => $product->id,
            'buyer_email' => 'buyer@example.com',
            'buyer_name' => 'Buyer',
            'qty' => 2,
            'total_price' => 0,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Stok produk tidak mencukupi. Sisa stok: 1.',
            ]);

        $this->assertSame(1, $product->fresh()->quantity);
    }

    public function test_out_of_stock_product_creates_seller_notification_with_microsite_info(): void
    {
        $product = $this->createProduct([
            'title' => 'E-Book Desain',
            'quantity' => 0,
        ]);
        $this->appearance->update([
            'title' => 'Toko Kreatif',
            'alias' => 'tokokreatif',
            'blocks_order' => 'profile,digitalproduct_'.$product->id,
        ]);

        $data = app(\App\Services\AdminSeller\DashboardService::class)->fetchSellerNotificationsData($this->seller);

        $oosNotif = collect($data['notifications'])->firstWhere('id', 'oos_'.$product->id);
        $this->assertNotNull($oosNotif);
        $this->assertSame('out_of_stock', $oosNotif['type']);
        $this->assertStringContainsString('E-Book Desain', $oosNotif['message']);
        $this->assertStringContainsString('Toko Kreatif', $oosNotif['message']);
        $this->assertStringContainsString('linkan.id/tokokreatif', $oosNotif['message']);
        $this->assertFalse($oosNotif['is_read']);
    }

    public function test_stock_hitting_zero_resets_read_state_and_broadcasts_seller_notification(): void
    {
        $product = $this->createProduct([
            'title' => 'Produk Terakhir',
            'price' => 0,
            'quantity' => 1,
        ]);
        $this->appearance->update(['blocks_order' => 'profile,digitalproduct_'.$product->id]);

        \Illuminate\Support\Facades\DB::table('notification_reads')->insert([
            'user_id' => $this->seller->id,
            'notification_key' => 'oos_'.$product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson(route('checkout', ['locale' => 'id', 'id' => $product->id]), [
            'name' => 'Buyer Terakhir',
            'email' => 'last@example.com',
            'qty' => 1,
        ])->assertOk();

        $this->assertSame(0, $product->fresh()->quantity);
        $this->assertDatabaseMissing('notification_reads', [
            'user_id' => $this->seller->id,
            'notification_key' => 'oos_'.$product->id,
        ]);

        Event::assertDispatched(\App\Events\SellerNotificationEvent::class, function ($event) {
            return $event->sellerId === $this->seller->id;
        });
    }
}
