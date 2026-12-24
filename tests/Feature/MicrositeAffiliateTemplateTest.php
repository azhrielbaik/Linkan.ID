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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MicrositeAffiliateTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $otherSeller;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seller = User::factory()->create(['username' => 'affowner', 'name' => 'Kurasi Raka']);
        $this->otherSeller = User::factory()->create(['username' => 'otheraff', 'name' => 'Kurasi Lain']);
    }

    public function test_creating_affiliate_microsite_populates_curated_links_template(): void
    {
        $response = $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Rekomendasi Raka',
            'alias' => 'affraka',
            'purpose' => 'affiliate',
            'bio' => '',
        ]);

        $appearance = Appearance::where('alias', 'affraka')->firstOrFail();

        $response->assertRedirect(route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id]));
        $response->assertSessionHas('success');
        $this->assertStringContainsString('Template Affiliate', session('success'));

        $this->assertSame('#047857', $appearance->theme_color);
        $this->assertSame('image', $appearance->background_type);
        $this->assertSame('mint breeze.webp', $appearance->background_color);
        $this->assertSame('classic', $appearance->profile_layout);
        $this->assertSame('rounded', $appearance->block_shape);
        $this->assertNotEmpty($appearance->bio);

        Storage::disk('public')->assertExists($appearance->banner);
        Storage::disk('public')->assertExists($appearance->profile_image);

        $texts = TextElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $images = ImageElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $dividers = DividerElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $socials = SocialMediaElement::where('appearance_id', $appearance->id)->orderBy('id')->get();

        $this->assertCount(5, $texts);
        $this->assertCount(2, $images);
        $this->assertCount(2, $dividers);
        $this->assertCount(1, $socials);
        $this->assertSame(0, DigitalProduct::where('user_id', $this->seller->id)->count());

        foreach ($texts as $text) {
            $plainText = strip_tags(html_entity_decode((string) $text->content));
            $this->assertLessThanOrEqual(250, str_word_count($plainText));
            $this->assertSame($this->seller->id, $text->user_id);
        }

        foreach ($images as $image) {
            Storage::disk('public')->assertExists($image->image_path);
            $this->assertStringStartsWith('elements/images/', $image->image_path);
            $this->assertNotEmpty($image->link_url);
        }

        // Verify blocks_order starts with profile followed by all 10 starter blocks.
        $blocksOrder = $appearance->getBlocksOrderArray();
        $this->assertSame('profile', $blocksOrder[0]);
        $this->assertCount(11, $blocksOrder);

        foreach ($texts as $text) {
            $this->assertContains('text_'.$text->id, $blocksOrder);
        }
        foreach ($images as $image) {
            $this->assertContains('image_'.$image->id, $blocksOrder);
        }
        foreach ($dividers as $divider) {
            $this->assertContains('divider_'.$divider->id, $blocksOrder);
        }
        $this->assertContains('social_'.$socials[0]->id, $blocksOrder);

        $this->assertSame(0, TextElement::where('user_id', $this->otherSeller->id)->count());
    }

    public function test_affiliate_template_media_is_isolated_per_microsite(): void
    {
        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Affiliate Satu',
            'alias' => 'affsatu',
            'purpose' => 'affiliate',
        ])->assertRedirect();

        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Affiliate Dua',
            'alias' => 'affdua',
            'purpose' => 'affiliate',
        ])->assertRedirect();

        $first = Appearance::where('alias', 'affsatu')->firstOrFail();
        $second = Appearance::where('alias', 'affdua')->firstOrFail();

        $this->assertNotSame($first->banner, $second->banner);
        $this->assertNotSame($first->profile_image, $second->profile_image);

        $firstImages = ImageElement::where('appearance_id', $first->id)->pluck('image_path')->all();
        $secondImages = ImageElement::where('appearance_id', $second->id)->pluck('image_path')->all();
        $this->assertEmpty(array_intersect($firstImages, $secondImages));
    }

    public function test_affiliate_template_renders_in_gallery_editor_and_public_profile(): void
    {
        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Affiliate Render',
            'alias' => 'affrender',
            'purpose' => 'affiliate',
        ])->assertRedirect();

        $appearance = Appearance::where('alias', 'affrender')->firstOrFail();
        $images = ImageElement::where('appearance_id', $appearance->id)->orderBy('id')->get();

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'gallery']))
            ->assertOk()
            ->assertSee('mint breeze.webp')
            ->assertDontSee('Template Siap Pakai');

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id]))
            ->assertOk()
            ->assertSee('Mint Breeze')
            ->assertSee($images[0]->image_path)
            ->assertSee($images[1]->image_path)
            ->assertSee('Gadget & Produktivitas')
            ->assertSee('Setup Meja & Harian')
            ->assertSee('Promo & Kode Voucher')
            ->assertSee('Transparansi & Cara Beli');

        $this->get(route('track.view', ['username' => $appearance->alias]))
            ->assertOk()
            ->assertSee('mint breeze.webp')
            ->assertSee($images[0]->image_path)
            ->assertSee($images[1]->image_path)
            ->assertSee('https://example.com/rekomendasi-utama')
            ->assertSee('https://example.com/kode-promo')
            ->assertSee('KURASI & REKOMENDASI PILIHAN')
            ->assertSee('Gadget & Produktivitas')
            ->assertSee('Promo & Kode Voucher')
            ->assertSee('https://tiktok.com/@kurasi.anda');
    }

    public function test_affiliate_template_preserves_custom_bio(): void
    {
        $customBio = 'Rekomendasi perlengkapan kerja dan promo harian pilihan.';

        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Affiliate Bio',
            'alias' => 'affbio',
            'purpose' => 'affiliate',
            'bio' => $customBio,
        ])->assertRedirect();

        $appearance = Appearance::where('alias', 'affbio')->firstOrFail();
        $this->assertSame($customBio, $appearance->bio);
    }
}

