<?php

namespace Tests\Feature;

use App\Http\Requests\StoreDigitalProductRequest;
use App\Http\Requests\UpdateDigitalProductRequest;
use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DigitalProductPhase1SafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->seller = User::factory()->create(['role' => 'admin_seller']);
    }

    public function test_deleting_microsite_preserves_master_product_and_storage_files(): void
    {
        Storage::fake('public');

        $mediaPath = 'product_images/keep-me.webp';
        $filePath = 'digital_products/keep-me.pdf';
        Storage::disk('public')->put($mediaPath, 'image bytes');
        Storage::disk('public')->put($filePath, 'pdf bytes');

        $product = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Master Produk Aman',
            'pricing_type' => 'fixed',
            'price' => 100000,
            'deliverable_type' => 'upload',
            'deliverable_url' => $filePath,
            'platform_type' => 'upload',
            'platform_file' => $filePath,
            'media_files' => [['path' => $mediaPath, 'url' => $mediaPath, 'type' => 'image/webp']],
            'image' => $mediaPath,
            'button_text' => 'Beli Sekarang',
        ]);

        $appearance = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Microsite Hapus',
            'alias' => 'microsite-hapus',
            'blocks_order' => 'profile,digitalproduct_'.$product->id,
        ]);

        $response = $this->actingAs($this->seller)->delete(route('admin.microsites.destroy', $appearance->id));

        $response->assertRedirect(route('admin.microsites.index', ['mode' => 'gallery']));
        $this->assertDatabaseMissing('appearances', ['id' => $appearance->id]);
        $this->assertDatabaseHas('digital_products', ['id' => $product->id, 'deleted_at' => null]);
        Storage::disk('public')->assertExists($mediaPath);
        Storage::disk('public')->assertExists($filePath);
    }

    public function test_updating_product_from_toko_without_stock_or_discount_preserves_existing_values(): void
    {
        $product = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Produk Promo Berstok',
            'description' => 'Deskripsi awal',
            'pricing_type' => 'fixed',
            'price' => 150000,
            'sale_price' => 99000,
            'has_quantity_limit' => true,
            'quantity' => 12,
            'platform_type' => 'other',
            'platform_url' => 'https://example.com/file',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/file',
            'button_text' => 'Beli Sekarang',
        ]);

        $response = $this->actingAs($this->seller)->put(route('admin.digital-products.update', $product->id), [
            'title' => 'Produk Promo Diubah Judul',
            'description' => 'Deskripsi baru',
            'platform_type' => 'other',
            'platform_url' => 'https://example.com/file',
            'price_raw' => 150000,
            'button_text' => 'Beli Sekarang',
        ]);

        $response->assertRedirect(route('admin.digital-products.index'));

        $product->refresh();
        $this->assertSame('Produk Promo Diubah Judul', $product->title);
        $this->assertEquals(99000, $product->sale_price);
        $this->assertTrue($product->has_quantity_limit);
        $this->assertSame(12, $product->quantity);
    }

    public function test_updating_product_from_microsite_preserves_existing_sale_price(): void
    {
        $product = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Produk Diskon Microsite',
            'description' => 'Deskripsi',
            'pricing_type' => 'fixed',
            'price' => 200000,
            'sale_price' => 120000,
            'has_quantity_limit' => true,
            'quantity' => 8,
            'platform_type' => 'external',
            'platform_url' => 'https://example.com/akses',
            'deliverable_type' => 'external',
            'deliverable_url' => 'https://example.com/akses',
            'button_text' => 'Beli Sekarang',
        ]);

        $response = $this->actingAs($this->seller)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => 'Produk Diskon Microsite Updated',
            'description' => 'Deskripsi baru',
            'pricing_type' => 'fixed',
            'price_fixed' => 200000,
            'has_quantity_limit' => '1',
            'deliverable_type' => 'external',
            'deliverable_url' => 'https://example.com/akses',
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $product->refresh();
        $this->assertSame('Produk Diskon Microsite Updated', $product->title);
        $this->assertEquals(120000, $product->sale_price);
        $this->assertSame(8, $product->quantity);
    }

    public function test_store_and_update_validation_allow_zero_quantity_and_aligned_file_mimes(): void
    {
        $storeRules = (new StoreDigitalProductRequest)->rules();
        $updateRules = (new UpdateDigitalProductRequest)->rules();

        $this->assertStringContainsString('min:0', $storeRules['quantity']);
        $this->assertStringContainsString('min:0', $updateRules['quantity']);
        $storePlatformFileRules = implode('|', array_filter($storeRules['platform_file'], 'is_string'));
        $this->assertStringContainsString('pdf,doc,docx,jpg,jpeg,png,zip,rar', $storePlatformFileRules);
        $this->assertStringContainsString('pdf,doc,docx,jpg,jpeg,png,zip,rar', $updateRules['platform_file']);

        $validator = Validator::make(['quantity' => 0], ['quantity' => $updateRules['quantity']]);
        $this->assertTrue($validator->passes());
    }

    public function test_dynamic_stock_badges_render_accurately_on_admin_and_public_detail_pages(): void
    {
        $lowStock = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Produk Menipis',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'has_quantity_limit' => true,
            'quantity' => 3,
            'is_active' => true,
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/low',
            'button_text' => 'Beli Sekarang',
        ]);

        $outOfStock = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Produk Habis',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'has_quantity_limit' => true,
            'quantity' => 0,
            'is_active' => true,
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/oos',
            'button_text' => 'Beli Sekarang',
        ]);

        $unlimited = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Produk Unlimited',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'has_quantity_limit' => false,
            'quantity' => null,
            'is_active' => true,
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/inf',
            'button_text' => 'Beli Sekarang',
        ]);

        $this->actingAs($this->seller)->get('/id/admin/digital-products/'.$lowStock->id)
            ->assertOk()->assertSee('Menipis: 3 pcs')->assertDontSee('>In Stock<', false);

        $this->actingAs($this->seller)->get('/id/admin/digital-products/'.$outOfStock->id)
            ->assertOk()->assertSee('Stok Habis')->assertDontSee('>In Stock<', false);

        $this->actingAs($this->seller)->get('/id/admin/digital-products/'.$unlimited->id)
            ->assertOk()->assertSee('∞ Tak Terbatas')->assertDontSee('>In Stock<', false);

        $this->get('/id/product/'.$lowStock->id)
            ->assertOk()->assertSee('Menipis: 3 pcs')->assertDontSee('>In Stock<', false);

        $this->get('/id/product/'.$outOfStock->id)
            ->assertOk()->assertSee(__('microsite.out_of_stock'))->assertDontSee('>In Stock<', false);
    }

    public function test_microsite_editor_renders_unlink_copy_and_global_impact_notice(): void
    {
        $product = DigitalProduct::create([
            'user_id' => $this->seller->id,
            'title' => 'Produk Etalase',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/etalase',
            'button_text' => 'Beli Sekarang',
        ]);

        $appearance = Appearance::create([
            'user_id' => $this->seller->id,
            'name' => 'Microsite Uji',
            'alias' => 'microsite-uji',
            'blocks_order' => 'profile,digitalproduct_'.$product->id,
        ]);

        $response = $this->actingAs($this->seller)->get(route('admin.microsites.index', [
            'mode' => 'edit',
            'id' => $appearance->id,
        ]));

        $response->assertOk();
        $response->assertSee('Lepas dari Microsite');
        $response->assertSee('fa-unlink', false);
        $response->assertSee('Perubahan detail &amp; harga berlaku untuk Toko dan semua microsite yang menampilkan produk ini.', false);
        $response->assertSee('Otomatis tersimpan di Toko &amp; langsung dipasang ke microsite ini', false);
    }

    public function test_store_accepts_pre_uploaded_deliverable_path_and_rejects_traversal(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('digital_products/ebook-demo.pdf', 'pdf-bytes');

        $response = $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.store'), [
                'title' => 'Ebook Preupload',
                'description' => 'Deskripsi valid',
                'platform_type' => 'upload',
                'uploaded_deliverable_path' => 'digital_products/ebook-demo.pdf',
                'price_raw' => 25000,
                'button_text' => 'Beli Sekarang',
            ]);

        $response->assertOk()->assertJson([
            'success' => true,
            'redirect' => route('admin.digital-products.index'),
        ]);

        $this->assertDatabaseHas('digital_products', [
            'user_id' => $this->seller->id,
            'title' => 'Ebook Preupload',
            'platform_type' => 'upload',
            'platform_file' => 'digital_products/ebook-demo.pdf',
        ]);

        $this->actingAs($this->seller)
            ->postJson(route('admin.digital-products.store'), [
                'title' => 'Ebook Traversal',
                'description' => 'Bad path',
                'platform_type' => 'upload',
                'uploaded_deliverable_path' => 'digital_products/../.env',
                'price_raw' => 25000,
                'button_text' => 'Beli Sekarang',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('uploaded_deliverable_path');
    }
}
