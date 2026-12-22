<?php

namespace Tests\Feature;

use App\Models\DigitalProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigitalProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Event::fake();
        $this->user = User::factory()->create();
    }

    public function test_store_digital_product_fixed_price_success(): void
    {
        $response = $this->actingAs($this->user)->postJson(route('admin.elements.digital-product.store'), [
            'title' => 'E-Book Laravel Mastery',
            'description' => 'Panduan lengkap Laravel.',
            'pricing_type' => 'fixed',
            'price_fixed' => 150000,
            'quantity_min' => 1,
            'has_quantity_limit' => '0',
            'is_scheduled' => '0',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/download',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'title' => 'E-Book Laravel Mastery',
            ]);

        $this->assertDatabaseHas('digital_products', [
            'title' => 'E-Book Laravel Mastery',
            'user_id' => $this->user->id,
            'pricing_type' => 'fixed',
            'price' => 150000,
        ]);
    }

    public function test_store_digital_product_pwyw_success(): void
    {
        $response = $this->actingAs($this->user)->postJson(route('admin.elements.digital-product.store'), [
            'title' => 'Template Design',
            'description' => 'Template untuk desainer.',
            'pricing_type' => 'pwyw',
            'price_min' => 10000,
            'price_max' => 50000,
            'quantity_min' => 1,
            'has_quantity_limit' => '0',
            'is_scheduled' => '0',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/download',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'title' => 'Template Design',
            ]);

        $this->assertDatabaseHas('digital_products', [
            'title' => 'Template Design',
            'user_id' => $this->user->id,
            'pricing_type' => 'pwyw',
            'price_min' => 10000,
            'price_max' => 50000,
        ]);
    }

    public function test_store_digital_product_validation_error(): void
    {
        // title is required
        $response = $this->actingAs($this->user)->postJson(route('admin.elements.digital-product.store'), [
            'description' => 'Tanpa judul',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    }

    public function test_destroy_digital_product_only_unpins_from_microsite_and_preserves_product(): void
    {
        $product = DigitalProduct::create([
            'user_id' => $this->user->id,
            'title' => 'Produk Tes',
            'description' => 'Deskripsi',
            'pricing_type' => 'fixed',
            'price' => 10000,
            'quantity_min' => 1,
            'has_quantity_limit' => false,
            'is_scheduled' => false,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/tes',
            'platform_type' => 'other',
            'button_text' => 'Beli',
        ]);

        $appearanceA = \App\Models\Appearance::create([
            'user_id' => $this->user->id,
            'name' => 'Microsite A',
            'alias' => 'microsite-a',
            'blocks_order' => 'profile,digitalproduct_'.$product->id.',text_1',
        ]);

        $appearanceB = \App\Models\Appearance::create([
            'user_id' => $this->user->id,
            'name' => 'Microsite B',
            'alias' => 'microsite-b',
            'blocks_order' => 'profile,digitalproduct_'.$product->id.',video_1',
        ]);

        $response = $this->actingAs($this->user)->deleteJson(
            route('admin.elements.digital-product.destroy', $product->id),
            ['appearance_id' => $appearanceA->id]
        );

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        // Produk TIDAK boleh terhapus dari database (harus tetap ada di Toko)
        $this->assertDatabaseHas('digital_products', [
            'id' => $product->id,
            'deleted_at' => null,
        ]);

        // Appearance A tidak lagi memiliki produk ini
        $appearanceA->refresh();
        $this->assertStringNotContainsString('digitalproduct_'.$product->id, (string) $appearanceA->blocks_order);

        // Appearance B TETAP memiliki produk ini
        $appearanceB->refresh();
        $this->assertStringContainsString('digitalproduct_'.$product->id, (string) $appearanceB->blocks_order);
    }

    public function test_store_digital_product_with_image_upload_success(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $imageFile = \Illuminate\Http\UploadedFile::fake()->image('sample_product.jpg', 600, 600);

        $response = $this->actingAs($this->user)->post(route('admin.elements.digital-product.store'), [
            'title' => 'Produk Dengan Gambar',
            'description' => 'Deskripsi produk gambar',
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'media_count' => 1,
            'media_0' => $imageFile,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/item',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'title' => 'Produk Dengan Gambar',
            ]);

        $product = DigitalProduct::where('title', 'Produk Dengan Gambar')->first();
        $this->assertNotNull($product);
        $this->assertNotNull($product->image);
        $this->assertNotEmpty($product->media_files);

        // Verify the webp file was generated and saved
        $storedPath = $product->media_files[0]['path'];
        $this->assertTrue(\Illuminate\Support\Str::endsWith($storedPath, '.webp'));
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($storedPath);
    }

    public function test_edit_existing_digital_product_and_add_image_success(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $product = DigitalProduct::create([
            'user_id' => $this->user->id,
            'title' => 'Produk Awal',
            'description' => 'Deskripsi lama',
            'pricing_type' => 'fixed',
            'price' => 25000,
            'platform_type' => 'other',
            'button_text' => 'Beli Sekarang',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/test',
        ]);

        $newImageFile = \Illuminate\Http\UploadedFile::fake()->image('new_cover.png', 500, 500);

        $response = $this->actingAs($this->user)->post(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => 'Produk Diedit',
            'description' => 'Deskripsi baru',
            'pricing_type' => 'fixed',
            'price_fixed' => 30000,
            'media_count' => 1,
            'media_0' => $newImageFile,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/test',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'id' => $product->id,
                'title' => 'Produk Diedit',
            ]);

        $product->refresh();
        $this->assertEquals('Produk Diedit', $product->title);
        $this->assertNotNull($product->image);
        $this->assertCount(1, $product->media_files);

        $storedPath = $product->media_files[0]['path'];
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($storedPath);
    }

    public function test_edit_existing_digital_product_retain_old_media_and_add_new_image_success(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        // Fake existing image in storage
        $oldImagePath = 'digital_products/media/old_product.webp';
        \Illuminate\Support\Facades\Storage::disk('public')->put($oldImagePath, 'fake image content');

        $product = DigitalProduct::create([
            'user_id' => $this->user->id,
            'title' => 'Produk Dua Gambar',
            'description' => 'Deskripsi',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'platform_type' => 'other',
            'button_text' => 'Beli Sekarang',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/test',
            'image' => $oldImagePath,
            'media_files' => [
                ['url' => $oldImagePath, 'type' => 'image/webp', 'path' => $oldImagePath],
            ],
        ]);

        $newImageFile = \Illuminate\Http\UploadedFile::fake()->image('second_image.jpg', 600, 600);

        $response = $this->actingAs($this->user)->post(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => 'Produk Dua Gambar Updated',
            'description' => 'Deskripsi',
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'existing_media' => json_encode([
                ['url' => '/storage/'.$oldImagePath], // simulating URL sent by JS preview
            ]),
            'media_count' => 1,
            'media_0' => $newImageFile,
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/test',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'id' => $product->id,
                'title' => 'Produk Dua Gambar Updated',
            ]);

        $product->refresh();
        $this->assertCount(2, $product->media_files);
        // Pastikan file lama tetap ada di disk
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($oldImagePath);
        // Pastikan file baru juga tersimpan di disk
        $newStoredPath = $product->media_files[1]['path'];
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($newStoredPath);
    }

    public function test_upload_deliverable_file_success(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $pdfFile = \Illuminate\Http\UploadedFile::fake()->create('panduan-produk.pdf', 512, 'application/pdf');

        $response = $this->actingAs($this->user)->postJson(
            route('admin.elements.digital-product.upload-deliverable'),
            ['deliverable_file' => $pdfFile]
        );

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'filename' => 'panduan-produk.pdf',
            ])
            ->assertJsonStructure(['success', 'path', 'filename', 'size']);

        $storedPath = (string) $response->json('path');
        $this->assertStringStartsWith('digital_products/', $storedPath);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($storedPath);
    }

    public function test_upload_deliverable_file_rejects_disallowed_extension(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $invalidFile = \Illuminate\Http\UploadedFile::fake()->create('shell.php', 10, 'application/x-php');

        $response = $this->actingAs($this->user)->postJson(
            route('admin.elements.digital-product.upload-deliverable'),
            ['deliverable_file' => $invalidFile]
        );

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['deliverable_file']);
    }

    public function test_store_digital_product_with_uploaded_deliverable_path_success(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $uploadedPath = 'digital_products/12345_ebook.pdf';
        \Illuminate\Support\Facades\Storage::disk('public')->put($uploadedPath, 'pdf content');

        $response = $this->actingAs($this->user)->postJson(route('admin.elements.digital-product.store'), [
            'title' => 'E-Book Preuploaded',
            'description' => 'Produk dengan file yang sudah diunggah lebih dulu.',
            'pricing_type' => 'fixed',
            'price_fixed' => 75000,
            'deliverable_type' => 'upload',
            'uploaded_deliverable_path' => $uploadedPath,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'title' => 'E-Book Preuploaded',
            ]);

        $this->assertDatabaseHas('digital_products', [
            'title' => 'E-Book Preuploaded',
            'platform_type' => 'upload',
            'platform_file' => $uploadedPath,
            'deliverable_url' => $uploadedPath,
        ]);
    }

    public function test_store_digital_product_rejects_invalid_uploaded_deliverable_path(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        foreach (['digital_products/../.env', 'digital_products/tidak-ada.pdf'] as $invalidPath) {
            $response = $this->actingAs($this->user)->postJson(route('admin.elements.digital-product.store'), [
                'title' => 'Produk Path Tidak Valid',
                'pricing_type' => 'fixed',
                'price_fixed' => 10000,
                'deliverable_type' => 'upload',
                'uploaded_deliverable_path' => $invalidPath,
            ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['uploaded_deliverable_path']);
        }
    }

    public function test_edit_digital_product_with_new_uploaded_deliverable_path_deletes_old_file(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $oldPath = 'digital_products/1000_old.pdf';
        $newPath = 'digital_products/2000_new.pdf';
        \Illuminate\Support\Facades\Storage::disk('public')->put($oldPath, 'old pdf');
        \Illuminate\Support\Facades\Storage::disk('public')->put($newPath, 'new pdf');

        $product = DigitalProduct::create([
            'user_id' => $this->user->id,
            'title' => 'Produk Update File',
            'description' => 'Deskripsi',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'platform_type' => 'upload',
            'platform_file' => $oldPath,
            'deliverable_type' => 'upload',
            'deliverable_url' => $oldPath,
            'button_text' => 'Beli Sekarang',
        ]);

        $response = $this->actingAs($this->user)->postJson(route('admin.elements.digital-product.store'), [
            'element_id' => $product->id,
            'title' => 'Produk Update File',
            'description' => 'Deskripsi',
            'pricing_type' => 'fixed',
            'price_fixed' => 50000,
            'deliverable_type' => 'upload',
            'uploaded_deliverable_path' => $newPath,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'id' => $product->id,
            ]);

        $product->refresh();
        $this->assertSame($newPath, $product->platform_file);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($oldPath);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($newPath);
    }

    public function test_store_dashboard_renders_dynamic_product_ratings_and_empty_stars_when_unrated(): void
    {
        $unratedProduct = DigitalProduct::create([
            'user_id' => $this->user->id,
            'title' => 'Produk Tanpa Rating',
            'pricing_type' => 'fixed',
            'price' => 25000,
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/unrated',
            'button_text' => 'Beli Sekarang',
        ]);

        // Hidden review must NOT affect visible rating
        \App\Models\ProductReview::create([
            'product_id' => $unratedProduct->id,
            'order_id' => 'ORD-HIDDEN-1',
            'buyer_name' => 'Pembeli Tersembunyi',
            'buyer_email' => 'hidden@example.com',
            'rating' => 5,
            'comment' => 'Disembunyikan',
            'is_visible' => false,
        ]);

        $ratedProduct = DigitalProduct::create([
            'user_id' => $this->user->id,
            'title' => 'Produk Rating 3.5',
            'pricing_type' => 'fixed',
            'price' => 50000,
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com/rated',
            'button_text' => 'Beli Sekarang',
        ]);

        \App\Models\ProductReview::create([
            'product_id' => $ratedProduct->id,
            'order_id' => 'ORD-RATED-1',
            'buyer_name' => 'Budi',
            'buyer_email' => 'budi@example.com',
            'rating' => 3,
            'comment' => 'Bagus',
            'is_visible' => true,
        ]);

        \App\Models\ProductReview::create([
            'product_id' => $ratedProduct->id,
            'order_id' => 'ORD-RATED-2',
            'buyer_name' => 'Siti',
            'buyer_email' => 'siti@example.com',
            'rating' => 4,
            'comment' => 'Mantap',
            'is_visible' => true,
        ]);

        $response = $this->actingAs($this->user)->get('/id/admin/digital-products');
        $response->assertOk();
        $response->assertSee('aria-label="Belum ada rating"', false);
        $response->assertSee('aria-label="Rating 3.5 dari 5 (2 ulasan)"', false);
        $response->assertSee('fa-star-half-alt star-filled', false);
        $response->assertSee('far fa-star star-empty', false);
    }
}
