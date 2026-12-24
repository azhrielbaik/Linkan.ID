<?php

namespace Tests\Feature;

use App\Models\Appearance;
use App\Models\DividerElement;
use App\Models\SocialMediaElement;
use App\Models\TextElement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MicrositePortfolioTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $otherSeller;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seller = User::factory()->create(['username' => 'portoowner', 'name' => 'Raka Pratama']);
        $this->otherSeller = User::factory()->create(['username' => 'otherowner', 'name' => 'Siti Aminah']);
    }

    public function test_creating_portfolio_microsite_populates_starter_elements_and_order(): void
    {
        $response = $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Portofolio Raka',
            'alias' => 'rakaporto',
            'purpose' => 'portofolio',
            'bio' => '',
        ]);

        $appearance = Appearance::where('alias', 'rakaporto')->firstOrFail();

        $response->assertRedirect(route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id]));
        $response->assertSessionHas('success');
        $this->assertStringContainsString('Template Portofolio', session('success'));

        $this->assertSame('#2563EB', $appearance->theme_color);
        $this->assertSame('color', $appearance->background_type);
        $this->assertSame('#F8FAFC', $appearance->background_color);
        $this->assertSame('classic', $appearance->profile_layout);
        $this->assertSame('rounded', $appearance->block_shape);
        $this->assertNotEmpty($appearance->bio);
        $this->assertNotEmpty($appearance->banner);
        $this->assertNotEmpty($appearance->profile_image);
        $this->assertStringStartsWith('appearances/banners/', $appearance->banner);
        $this->assertStringStartsWith('appearances/profiles/', $appearance->profile_image);
        Storage::disk('public')->assertExists($appearance->banner);
        Storage::disk('public')->assertExists($appearance->profile_image);

        $texts = TextElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $dividers = DividerElement::where('appearance_id', $appearance->id)->orderBy('id')->get();
        $socials = SocialMediaElement::where('appearance_id', $appearance->id)->orderBy('id')->get();

        $this->assertCount(5, $texts);
        $this->assertCount(2, $dividers);
        $this->assertCount(1, $socials);

        // Every text block must remain comfortably within the editor's 250-word limit.
        foreach ($texts as $text) {
            $plainText = strip_tags(html_entity_decode((string) $text->content));
            $this->assertLessThanOrEqual(250, str_word_count($plainText));
            $this->assertSame($this->seller->id, $text->user_id);
            $this->assertTrue($text->is_active);
        }

        // Accordion buttons must keep FontAwesome icons and meaningful labels.
        $buttonLabels = $texts->where('has_button', true)->pluck('button_text')->values()->all();
        $this->assertSame([
            'Keahlian & Layanan',
            'Karya Pilihan',
            'Pengalaman & Pencapaian',
            'Kontak & Kolaborasi',
        ], $buttonLabels);

        foreach ($texts->where('has_button', true) as $accordion) {
            $this->assertSame('fontawesome', $accordion->button_icon_type);
            $this->assertNotEmpty($accordion->button_icon_value);
        }

        // blocks_order must start with profile followed by every created starter element.
        $blocksOrder = $appearance->getBlocksOrderArray();
        $this->assertSame('profile', $blocksOrder[0]);
        $this->assertCount(9, $blocksOrder);

        foreach ($texts as $text) {
            $this->assertContains('text_'.$text->id, $blocksOrder);
        }
        foreach ($dividers as $divider) {
            $this->assertContains('divider_'.$divider->id, $blocksOrder);
        }
        foreach ($socials as $social) {
            $this->assertContains('social_'.$social->id, $blocksOrder);
            $this->assertArrayHasKey('linkedin', $social->platforms);
            $this->assertArrayHasKey('instagram', $social->platforms);
            $this->assertArrayHasKey('whatsapp', $social->platforms);
            $this->assertArrayHasKey('email', $social->platforms);
        }

        // Ensure elements do not leak to other users.
        $this->assertSame(0, TextElement::where('user_id', $this->otherSeller->id)->count());
    }

    public function test_custom_bio_is_preserved_for_portfolio_template(): void
    {
        $customBio = 'Product Designer spesialis aplikasi fintech dan SaaS.';

        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Bio Khusus',
            'alias' => 'biokhusus',
            'purpose' => 'portofolio',
            'bio' => $customBio,
        ])->assertRedirect();

        $appearance = Appearance::where('alias', 'biokhusus')->firstOrFail();
        $this->assertSame($customBio, $appearance->bio);
    }

    public function test_portfolio_default_media_uses_isolated_storage_copies(): void
    {
        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Portofolio Satu',
            'alias' => 'portosatu',
            'purpose' => 'portofolio',
        ])->assertRedirect();

        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Portofolio Dua',
            'alias' => 'portodua',
            'purpose' => 'portofolio',
        ])->assertRedirect();

        $first = Appearance::where('alias', 'portosatu')->firstOrFail();
        $second = Appearance::where('alias', 'portodua')->firstOrFail();

        $this->assertNotSame($first->banner, $second->banner);
        $this->assertNotSame($first->profile_image, $second->profile_image);
        Storage::disk('public')->assertExists($first->banner);
        Storage::disk('public')->assertExists($second->banner);
        Storage::disk('public')->assertExists($first->profile_image);
        Storage::disk('public')->assertExists($second->profile_image);
    }

    public function test_portfolio_template_renders_in_editor_and_public_profile(): void
    {
        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Render Test',
            'alias' => 'rendertest',
            'purpose' => 'portofolio',
        ])->assertRedirect();

        $appearance = Appearance::where('alias', 'rendertest')->firstOrFail();

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id]))
            ->assertOk()
            ->assertSee($appearance->banner)
            ->assertSee($appearance->profile_image)
            ->assertSee('Keahlian & Layanan')
            ->assertSee('Karya Pilihan')
            ->assertSee('Pengalaman & Pencapaian')
            ->assertSee('Kontak & Kolaborasi')
            ->assertSee('fas fa-briefcase', false);

        $this->get(route('track.view', ['username' => $appearance->alias]))
            ->assertOk()
            ->assertSee($appearance->banner)
            ->assertSee($appearance->profile_image)
            ->assertSee('PORTOFOLIO PROFESIONAL')
            ->assertSee('Keahlian & Layanan')
            ->assertSee('Karya Pilihan')
            ->assertSee('Pengalaman & Pencapaian')
            ->assertSee('Kontak & Kolaborasi')
            ->assertSee('https://linkedin.com/in/nama-anda');
    }

    public function test_create_modal_does_not_show_template_badge_text(): void
    {
        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'gallery']))
            ->assertOk()
            ->assertDontSee('Template Siap Pakai');
    }

    public function test_gallery_delete_button_uses_shared_confirm_modal(): void
    {
        Appearance::create([
            'user_id' => $this->seller->id,
            'title' => 'Portofolio Uji',
            'name' => 'Raka',
            'alias' => 'portouji',
            'blocks_order' => 'profile',
        ]);

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'gallery']))
            ->assertOk()
            ->assertSee('id="customDeleteConfirmModal"', false)
            ->assertSee('js-delete-microsite', false)
            ->assertSee('data-delete-microsite-form', false)
            ->assertDontSee('onsubmit="return confirm', false);
    }

    public function test_mobile_url_bar_truncates_long_alias_while_desktop_keeps_full_alias(): void
    {
        $longAppearance = Appearance::create([
            'user_id' => $this->seller->id,
            'title' => 'Domain Panjang',
            'name' => 'Darsono',
            'alias' => 'darsonopro12',
            'blocks_order' => 'profile',
        ]);

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'edit', 'id' => $longAppearance->id]))
            ->assertOk()
            ->assertSee('css/pages/microsite/_phone-preview.css?v=', false)
            ->assertSee('css/pages/microsite/_responsive.css?v=', false)
            ->assertSee('title="linkan.id/darsonopro12"', false)
            ->assertSee('domain-username-full">darsonopro12</span>', false)
            ->assertSee('domain-username-mobile">darsonopr<span class="domain-ellipsis-fade"', false);

        $shortAppearance = Appearance::create([
            'user_id' => $this->seller->id,
            'title' => 'Domain Pendek',
            'name' => 'Darsono',
            'alias' => 'darsono',
            'blocks_order' => 'profile',
        ]);

        $this->actingAs($this->seller)
            ->get(route('admin.microsites.index', ['mode' => 'edit', 'id' => $shortAppearance->id]))
            ->assertOk()
            ->assertSee('title="linkan.id/darsono"', false)
            ->assertSee('domain-username-full">darsono</span>', false)
            ->assertDontSee('class="domain-ellipsis-fade"', false);
    }

    public function test_other_purpose_adds_profile_defaults_only_without_content_elements(): void
    {
        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Microsite lainnya',
            'alias' => 'nplainnya',
            'purpose' => 'lainnya',
            'bio' => '',
        ])->assertRedirect();

        $appearance = Appearance::where('alias', 'nplainnya')->firstOrFail();

        $this->assertSame(['profile'], $appearance->getBlocksOrderArray());
        $this->assertSame('#B45309', $appearance->theme_color);
        $this->assertSame('color', $appearance->background_type);
        $this->assertSame('#F8FAFC', $appearance->background_color);
        $this->assertSame('Nama Profil Anda', $appearance->name);
        $this->assertNotEmpty($appearance->bio);
        $this->assertNotEmpty($appearance->banner);
        $this->assertNotEmpty($appearance->profile_image);
        Storage::disk('public')->assertExists($appearance->banner);
        Storage::disk('public')->assertExists($appearance->profile_image);
        $this->assertSame(0, TextElement::where('appearance_id', $appearance->id)->count());
        $this->assertSame(0, DividerElement::where('appearance_id', $appearance->id)->count());
        $this->assertSame(0, SocialMediaElement::where('appearance_id', $appearance->id)->count());

        $this->actingAs($this->seller)->post(route('admin.microsites.store'), [
            'title' => 'Lainnya Bio Khusus',
            'alias' => 'lainbio',
            'purpose' => 'lainnya',
            'bio' => 'Bio kustom user sendiri.',
        ])->assertRedirect();

        $custom = Appearance::where('alias', 'lainbio')->firstOrFail();
        $this->assertSame('Bio kustom user sendiri.', $custom->bio);
        $this->assertNotSame($appearance->banner, $custom->banner);
        $this->assertNotSame($appearance->profile_image, $custom->profile_image);
    }
}
