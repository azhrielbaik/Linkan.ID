<?php

namespace Tests\Feature;

use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\DividerElement;
use App\Models\ImageElement;
use App\Models\SocialMediaElement;
use App\Models\TextElement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MicrositeMarketingTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $otherSeller;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seller = User::factory()->create(['username' => 'tokoowner', 'name' => 'Toko Raka']);
        $this->otherSeller = User::factory()->create(['username' => 'otherstore', 'name' => 'Toko Lain']);
    }

    public function test_creating_marketing_microsite_populates_full_storefront_template(): void
    {
        $response = $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Toko Digital Raka',
            'alias' => 'tokoraka',
            'purpose' => 'marketing',
            'bio' => '',
        ]);

        $appearance = Appearance::where('alias', 'tokoraka')->firstOrFail();

        $response->assertRedirect(route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id]));
        $response->assertSessionHas('success');
        $this->assertStringContainsString('Template Product Sales / Marketing', session('success'));

        $this->assertSame('#C2410C', $appearance->theme_color);
        $this->assertSame('image', $appearance->background_type);
        $this->assertSame('warm studio.webp', $appearance->background_color);
        $this->assertSame('classic', $appearance->profile_layout);
        $this->assertSame('rounded', $appearance->block_shape);
        $this->assertNotEmpty($appearance->bio);

        Storage::disk('public')->assertExists($appearance->banner);
        Storage::disk('public')->assertExists($appearance->profile_image);

        $texts = TextElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $images = ImageElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $dividers = DividerElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $socials = SocialMediaElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $products = DigitalProduct::where('user_id', $this->seller->id)->orderBy('id')->get();

        $this->assertCount(6, $texts);
        $this->assertCount(1, $images);
        $this->assertCount(3, $dividers);
        $this->assertCount(1, $socials);
        $this->assertCount(2, $products);

        // Verify every text block stays within editor's 250-word limit.
        foreach ($texts as $text) {
            $plainText = strip_tags(html_entity_decode((string) $text->content));
            $this->assertLessThanOrEqual(250, str_word_count($plainText));
            $this->assertSame($this->seller->id, $text->user_id);
        }

        // Verify promo image was copied into isolated storage.
        Storage::disk('public')->assertExists($images[0]->image_path);
        $this->assertStringStartsWith('elements/images/', $images[0]->image_path);

        // Verify dummy products stay pending for admin safety while visible on the microsite.
        foreach ($products as $product) {
            $this->assertSame('pending', $product->verification_status);
            $this->assertTrue((bool) $product->is_active);
            $this->assertTrue($product->has_quantity_limit);
            $this->assertGreaterThan(0, $product->quantity);
            $this->assertNotEmpty($product->image);
            Storage::disk('public')->assertExists($product->image);
            $this->assertTrue(
                DB::table('appearance_product')
                    ->where('appearance_id', $appearance->id)
                    ->where('digital_product_id', $product->id)
                    ->exists()
            );
        }

        // Verify blocks_order integrity (profile + 13 storefront blocks).
        $blocksOrder = $appearance->getBlocksOrderArray();
        $this->assertSame('profile', $blocksOrder[0]);
        $this->assertCount(14, $blocksOrder);

        foreach ($texts as $text) {
            $this->assertContains('text_'.$text->id, $blocksOrder);
        }
        $this->assertContains('image_'.$images[0]->id, $blocksOrder);
        foreach ($dividers as $divider) {
            $this->assertContains('divider_'.$divider->id, $blocksOrder);
        }
        foreach ($products as $product) {
            $this->assertContains('digitalproduct_'.$product->id, $blocksOrder);
        }
        $this->assertContains('social_'.$socials[0]->id, $blocksOrder);

        // Ensure nothing leaked to other sellers.
        $this->assertSame(0, DigitalProduct::where('user_id', $this->otherSeller->id)->count());
    }

    public function test_marketing_template_media_is_isolated_per_microsite(): void
    {
        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Toko Satu',
            'alias' => 'tokosatu',
            'purpose' => 'marketing',
        ])->assertRedirect();

        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Toko Dua',
            'alias' => 'tokodua',
            'purpose' => 'marketing',
        ])->assertRedirect();

        $first = Appearance::where('alias', 'tokosatu')->firstOrFail();
        $second = Appearance::where('alias', 'tokodua')->firstOrFail();

        $this->assertNotSame($first->banner, $second->banner);
        $this->assertNotSame($first->profile_image, $second->profile_image);

        $firstImg = ImageElement::where('appearance_id', $first->id)->firstOrFail();
        $secondImg = ImageElement::where('appearance_id', $second->id)->firstOrFail();
        $this->assertNotSame($firstImg->image_path, $secondImg->image_path);
    }

    public function test_marketing_template_renders_in_editor_gallery_and_public_profile(): void
    {
        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Toko Render',
            'alias' => 'tokorender',
            'purpose' => 'marketing',
        ])->assertRedirect();

        $appearance = Appearance::where('alias', 'tokorender')->firstOrFail();
        $promoImage = ImageElement::where('appearance_id', $appearance->id)->firstOrFail();

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'gallery']))
            ->assertOk()
            ->assertSee('warm studio.webp')
            ->assertDontSee('Template Siap Pakai');

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id]))
            ->assertOk()
            ->assertSee('Warm Studio')
            ->assertSee($promoImage->image_path)
            ->assertSee('[Contoh] E-Book Panduan Jualan')
            ->assertSee('[Contoh] Template Konten Promo')
            ->assertSee('Kenapa Pilih Kami')
            ->assertSee('Cara Pemesanan')
            ->assertSee('Pertanyaan Umum (FAQ)')
            ->assertSee('Bantuan & Kontak Toko');

        $this->get(route('track.view', ['username' => $appearance->alias]))
            ->assertOk()
            ->assertSee('warm studio.webp')
            ->assertSee($promoImage->image_path)
            ->assertSee('TOKO RESMI')
            ->assertSee('[Contoh] E-Book Panduan Jualan')
            ->assertSee('[Contoh] Template Konten Promo')
            ->assertSee('Kenapa Pilih Kami')
            ->assertSee('Cara Pemesanan')
            ->assertSee('Pertanyaan Umum (FAQ)')
            ->assertSee('Bantuan & Kontak Toko')
            ->assertSee('https://wa.me/6281234567890');
    }

    public function test_marketing_template_preserves_custom_bio(): void
    {
        $customBio = 'Semua kebutuhan desain dan template bisnis Anda di satu tempat.';

        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Toko Bio',
            'alias' => 'tokobio',
            'purpose' => 'marketing',
            'bio' => $customBio,
        ])->assertRedirect();

        $appearance = Appearance::where('alias', 'tokobio')->firstOrFail();
        $this->assertSame($customBio, $appearance->bio);
    }
}
