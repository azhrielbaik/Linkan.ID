<?php

namespace App\Services\AdminSeller;

use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\ImageElement;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MicrositeTemplateService
{
    public const PORTFOLIO_PURPOSE = 'portofolio';

    public const MARKETING_PURPOSE = 'marketing';

    public const AFFILIATE_PURPOSE = 'affiliate';

    public const OTHER_PURPOSE = 'lainnya';

    private const PORTFOLIO_THEME_COLOR = '#2563EB';

    private const PORTFOLIO_DARK_ACCENT = '#1E293B';

    private const PORTFOLIO_BACKGROUND_COLOR = '#F8FAFC';

    private const PORTFOLIO_DEFAULT_BIO = 'Desainer & Kreator Digital — membantu brand dan bisnis tampil lebih profesional melalui solusi yang fungsional. Ganti bio ini sesuai keahlian Anda.';

    private const PORTFOLIO_BANNER_ASSET = 'images/templates/portfolio/banner.webp';

    private const PORTFOLIO_AVATAR_ASSET = 'images/templates/portfolio/avatar.webp';

    private const MARKETING_THEME_COLOR = '#C2410C';

    private const MARKETING_DARK_ACCENT = '#1C1917';

    private const MARKETING_BACKGROUND_IMAGE = 'warm studio.webp';

    private const MARKETING_DEFAULT_BIO = 'Katalog resmi produk digital pilihan. Akses instan setelah pembayaran, siap membantu kebutuhan bisnis dan kreasi Anda.';

    private const MARKETING_BANNER_ASSET = 'images/templates/marketing/banner.webp';

    private const MARKETING_AVATAR_ASSET = 'images/templates/marketing/avatar.webp';

    private const MARKETING_PROMO_ASSET = 'images/templates/marketing/promo-card.webp';

    private const MARKETING_EBOOK_ASSET = 'images/templates/marketing/product-ebook.webp';

    private const MARKETING_TEMPLATE_ASSET = 'images/templates/marketing/product-template.webp';

    private const AFFILIATE_THEME_COLOR = '#047857';

    private const AFFILIATE_DARK_ACCENT = '#064E3B';

    private const AFFILIATE_BACKGROUND_IMAGE = 'mint breeze.webp';

    private const AFFILIATE_DEFAULT_BIO = 'Kurasi produk dan promo pilihan yang sudah dipakai atau dicek langsung. Klik kategori di bawah untuk menuju link pembelian resmi.';

    private const AFFILIATE_BANNER_ASSET = 'images/templates/affiliate/banner.webp';

    private const AFFILIATE_AVATAR_ASSET = 'images/templates/affiliate/avatar.webp';

    private const AFFILIATE_PICKS_ASSET = 'images/templates/affiliate/showcase-picks.webp';

    private const AFFILIATE_DEALS_ASSET = 'images/templates/affiliate/showcase-deals.webp';

    private const OTHER_THEME_COLOR = '#B45309';

    private const OTHER_BACKGROUND_COLOR = '#F8FAFC';

    private const OTHER_DEFAULT_NAME = 'Nama Profil Anda';

    private const OTHER_DEFAULT_BIO = 'Tulis deskripsi singkat tentang diri, proyek, atau halaman Anda di sini. Semua bagian dapat Anda sesuaikan kapan saja.';

    private const OTHER_BANNER_ASSET = 'images/templates/other/banner.webp';

    private const OTHER_AVATAR_ASSET = 'images/templates/other/avatar.webp';

    public function __construct(
        private readonly MicrositeElementManager $elementManager
    ) {}

    public function hasTemplate(string $purpose): bool
    {
        return in_array($purpose, [
            self::PORTFOLIO_PURPOSE,
            self::MARKETING_PURPOSE,
            self::AFFILIATE_PURPOSE,
        ], true);
    }

    public function templateLabel(string $purpose): ?string
    {
        return match ($purpose) {
            self::PORTFOLIO_PURPOSE => 'Template Portofolio',
            self::MARKETING_PURPOSE => 'Template Product Sales / Marketing',
            self::AFFILIATE_PURPOSE => 'Template Affiliate',
            default => null,
        };
    }

    /**
     * Apply starter appearance defaults and dummy elements for supported templates.
     *
     * @return int Number of starter blocks created.
     */
    public function applyTemplate(Appearance $appearance, User $user, string $purpose): int
    {
        return match ($purpose) {
            self::PORTFOLIO_PURPOSE => $this->applyDefinition($appearance, $user, $this->portfolioDefinition()),
            self::MARKETING_PURPOSE => $this->applyDefinition($appearance, $user, $this->marketingDefinition()),
            self::AFFILIATE_PURPOSE => $this->applyDefinition($appearance, $user, $this->affiliateDefinition()),
            self::OTHER_PURPOSE => $this->applyDefinition($appearance, $user, $this->otherDefinition()),
            default => 0,
        };
    }

    /**
     * @param  array{defaults: array<string, mixed>, blocks: array<int, array<string, mixed>>}  $definition
     */
    private function applyDefinition(Appearance $appearance, User $user, array $definition): int
    {
        $this->applyAppearanceDefaults($appearance, $definition['defaults']);

        foreach ($definition['blocks'] as $block) {
            $this->createBlock($appearance, $user, $block);
        }

        return count($definition['blocks']);
    }

    /**
     * @param  array<string, mixed>  $defaults
     */
    private function applyAppearanceDefaults(Appearance $appearance, array $defaults): void
    {
        $appearance->theme_color = $defaults['theme_color'];
        $appearance->background_type = $defaults['background_type'];
        $appearance->background_color = $defaults['background_color'];
        $appearance->profile_layout = $defaults['profile_layout'] ?? 'classic';
        $appearance->block_shape = $defaults['block_shape'] ?? 'rounded';

        if (! blank($defaults['name'] ?? null)) {
            $appearance->name = $defaults['name'];
        }

        if (blank($appearance->bio)) {
            $appearance->bio = $defaults['bio'];
        }

        if (empty($appearance->getBlocksOrderArray())) {
            $appearance->blocks_order = ['profile'];
        }

        $bannerPath = $this->copyTemplateAsset($appearance->banner, $defaults['banner_asset'], 'appearances/banners');
        if ($bannerPath !== null) {
            $appearance->banner = $bannerPath;
        }

        $avatarPath = $this->copyTemplateAsset($appearance->profile_image, $defaults['avatar_asset'], 'appearances/profiles');
        if ($avatarPath !== null) {
            $appearance->profile_image = $avatarPath;
        }

        $appearance->save();
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function createBlock(Appearance $appearance, User $user, array $block): void
    {
        $userId = (int) $user->id;
        $appearanceId = (int) $appearance->id;

        match ($block['kind']) {
            'text' => $this->elementManager->storeText($userId, $appearanceId, $block['data']),
            'divider' => $this->elementManager->storeDivider($userId, $appearanceId, $block['type'], $block['size']),
            'social' => $this->elementManager->storeSocial($userId, $appearanceId, $block['platforms']),
            'image' => $this->createTemplateImageElement($userId, $appearanceId, $block['asset'], $block['link_url'] ?? null),
            'digital_product' => $this->createTemplateDigitalProduct($appearance, $userId, $block['data'], $block['asset']),
        };
    }

    private function createTemplateImageElement(int $userId, int $appearanceId, string $asset, ?string $linkUrl = null): void
    {
        $storedPath = $this->copyTemplateAsset(null, $asset, 'elements/images');
        if ($storedPath === null) {
            return;
        }

        $maxOrder = ImageElement::where('appearance_id', $appearanceId)->max('order_position');

        $element = new ImageElement;
        $element->user_id = $userId;
        $element->appearance_id = $appearanceId;
        $element->image_path = $storedPath;
        $element->link_url = $linkUrl;
        $element->order_position = $maxOrder ? $maxOrder + 1 : 1;
        $element->is_active = true;
        $element->save();

        $this->elementManager->addBlockToAppearance($appearanceId, $userId, 'image_'.$element->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createTemplateDigitalProduct(Appearance $appearance, int $userId, array $data, string $asset): void
    {
        $storedImagePath = $this->copyTemplateAsset(null, $asset, 'digital_products');
        $mediaFiles = $storedImagePath !== null
            ? [['path' => $storedImagePath, 'type' => 'image/webp']]
            : [];

        $product = DigitalProduct::withoutEvents(function () use ($userId, $data, $storedImagePath, $mediaFiles) {
            return DigitalProduct::create([
                'user_id' => $userId,
                'title' => $data['title'],
                'description' => $data['description'],
                'image' => $storedImagePath,
                'media_files' => $mediaFiles,
                'price' => $data['price'],
                'pricing_type' => 'fixed',
                'platform_type' => 'other',
                'platform_url' => $data['url'],
                'deliverable_type' => 'other',
                'deliverable_url' => $data['url'],
                'has_quantity_limit' => true,
                'quantity_min' => 1,
                'quantity' => $data['quantity'],
                'button_text' => $data['button_text'],
                'is_active' => true,
                'verification_status' => 'pending',
            ]);
        });

        $freshAppearance = Appearance::where('id', $appearance->id)->where('user_id', $userId)->first();
        if (! $freshAppearance) {
            return;
        }

        $freshAppearance->addBlock('digitalproduct_'.$product->id);
        $freshAppearance->attachDigitalProductPivot((int) $product->id);
    }

    private function copyTemplateAsset(?string $existingPath, string $relativePublicAsset, string $targetDirectory): ?string
    {
        if (! blank($existingPath)) {
            return null;
        }

        $sourcePath = public_path($relativePublicAsset);
        if (! is_file($sourcePath)) {
            return null;
        }

        $contents = file_get_contents($sourcePath);
        if ($contents === false) {
            return null;
        }

        $targetPath = $targetDirectory.'/'.time().'_'.Str::random(10).'.webp';
        Storage::disk('public')->put($targetPath, $contents);

        return $targetPath;
    }

    /**
     * @return array{defaults: array<string, mixed>, blocks: array<int, array<string, mixed>>}
     */
    private function portfolioDefinition(): array
    {
        return [
            'defaults' => [
                'theme_color' => self::PORTFOLIO_THEME_COLOR,
                'background_type' => 'color',
                'background_color' => self::PORTFOLIO_BACKGROUND_COLOR,
                'profile_layout' => 'classic',
                'block_shape' => 'rounded',
                'bio' => self::PORTFOLIO_DEFAULT_BIO,
                'banner_asset' => self::PORTFOLIO_BANNER_ASSET,
                'avatar_asset' => self::PORTFOLIO_AVATAR_ASSET,
            ],
            'blocks' => $this->portfolioBlocks(),
        ];
    }

    /**
     * @return array{defaults: array<string, mixed>, blocks: array<int, array<string, mixed>>}
     */
    private function marketingDefinition(): array
    {
        return [
            'defaults' => [
                'theme_color' => self::MARKETING_THEME_COLOR,
                'background_type' => 'image',
                'background_color' => self::MARKETING_BACKGROUND_IMAGE,
                'profile_layout' => 'classic',
                'block_shape' => 'rounded',
                'bio' => self::MARKETING_DEFAULT_BIO,
                'banner_asset' => self::MARKETING_BANNER_ASSET,
                'avatar_asset' => self::MARKETING_AVATAR_ASSET,
            ],
            'blocks' => $this->marketingBlocks(),
        ];
    }

    /**
     * @return array{defaults: array<string, mixed>, blocks: array<int, array<string, mixed>>}
     */
    private function affiliateDefinition(): array
    {
        return [
            'defaults' => [
                'theme_color' => self::AFFILIATE_THEME_COLOR,
                'background_type' => 'image',
                'background_color' => self::AFFILIATE_BACKGROUND_IMAGE,
                'profile_layout' => 'classic',
                'block_shape' => 'rounded',
                'bio' => self::AFFILIATE_DEFAULT_BIO,
                'banner_asset' => self::AFFILIATE_BANNER_ASSET,
                'avatar_asset' => self::AFFILIATE_AVATAR_ASSET,
            ],
            'blocks' => $this->affiliateBlocks(),
        ];
    }

    /**
     * Profile-only defaults for "Lainnya" (no starter content elements).
     *
     * @return array{defaults: array<string, mixed>, blocks: array<int, array<string, mixed>>}
     */
    private function otherDefinition(): array
    {
        return [
            'defaults' => [
                'theme_color' => self::OTHER_THEME_COLOR,
                'background_type' => 'color',
                'background_color' => self::OTHER_BACKGROUND_COLOR,
                'profile_layout' => 'classic',
                'block_shape' => 'rounded',
                'name' => self::OTHER_DEFAULT_NAME,
                'bio' => self::OTHER_DEFAULT_BIO,
                'banner_asset' => self::OTHER_BANNER_ASSET,
                'avatar_asset' => self::OTHER_AVATAR_ASSET,
            ],
            'blocks' => [],
        ];
    }

    /**
     * Starter dummy blocks for the Portofolio template.
     * Every text block stays comfortably below the 250-word editor limit.
     *
     * @return array<int, array<string, mixed>>
     */
    private function portfolioBlocks(): array
    {
        return [
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<div style="text-align: center; line-height: 1.6;">'
                        .'<p style="margin: 0 0 6px 0; font-size: 13px; font-weight: 700; color: #2563EB; letter-spacing: 0.04em;">PORTOFOLIO PROFESIONAL</p>'
                        .'<p style="margin: 0 0 8px 0; font-size: 18px; font-weight: 700; color: #0F172A;">Halo, saya [Nama Anda] — [Peran / Profesi Anda]</p>'
                        .'<p style="margin: 0; font-size: 14px; color: #475569;">Tuliskan ringkasan singkat tentang pengalaman, nilai tambah, dan jenis proyek yang paling Anda kuasai. Seluruh bagian di bawah ini dapat Anda ubah atau hapus sesuai kebutuhan.</p>'
                        .'</div>',
                    'has_button' => false,
                ],
            ],
            [
                'kind' => 'divider',
                'type' => 'line',
                'size' => 20,
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 10px 0;"><strong>Layanan yang saya tawarkan (contoh):</strong></p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.7;">'
                        .'<li><strong>UI/UX &amp; Desain Web:</strong> Rancangan tampilan modern, responsif, dan mudah digunakan.</li>'
                        .'<li><strong>Pengembangan Landing Page:</strong> Pembuatan halaman promosi cepat dan siap konversi.</li>'
                        .'<li><strong>Identitas Visual:</strong> Logo, panduan warna, dan materi konten media sosial.</li>'
                        .'</ul>'
                        .'<p style="margin: 10px 0 0 0; font-size: 13px; color: #64748B;"><em>Edit bagian ini untuk menyesuaikan layanan utama Anda.</em></p>',
                    'has_button' => true,
                    'button_text' => 'Keahlian & Layanan',
                    'button_color' => self::PORTFOLIO_THEME_COLOR,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-briefcase',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 10px 0;"><strong>Contoh proyek pilihan:</strong></p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.7;">'
                        .'<li><strong>Redesain Aplikasi Toko Online (2025):</strong> Menyederhanakan alur checkout sehingga transaksi selesai lebih cepat.</li>'
                        .'<li><strong>Website Company Profile Klien A (2024):</strong> Membangun tampilan profesional untuk meningkatkan kepercayaan calon mitra.</li>'
                        .'<li><strong>Kampanye Konten Brand B (2024):</strong> Menyusun aset visual konsisten untuk peluncuran produk baru.</li>'
                        .'</ul>'
                        .'<p style="margin: 10px 0 0 0; font-size: 13px; color: #64748B;"><em>Ganti dengan karya terbaik Anda dan tambahkan tautan demo jika ada.</em></p>',
                    'has_button' => true,
                    'button_text' => 'Karya Pilihan',
                    'button_color' => self::PORTFOLIO_DARK_ACCENT,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-folder-open',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 10px 0;"><strong>Ringkasan pengalaman &amp; pencapaian:</strong></p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.7;">'
                        .'<li><strong>[Posisi Anda] — [Nama Perusahaan] (2023 – Sekarang):</strong> Menangani perencanaan dan eksekusi proyek utama.</li>'
                        .'<li><strong>Freelance [Bidang Anda] (2021 – 2023):</strong> Membantu berbagai klien UMKM dan kreator membangun hadir digital.</li>'
                        .'<li><strong>Pendidikan / Sertifikasi:</strong> [Nama Jurusan atau Sertifikasi Relevan].</li>'
                        .'</ul>',
                    'has_button' => true,
                    'button_text' => 'Pengalaman & Pencapaian',
                    'button_color' => self::PORTFOLIO_DARK_ACCENT,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-award',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 8px 0;"><strong>Terbuka untuk proyek freelance, kolaborasi, dan peluang kerja sama.</strong></p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.7;">'
                        .'<li><strong>Email:</strong> halo@namaanda.com</li>'
                        .'<li><strong>WhatsApp:</strong> +62 812-3456-7890</li>'
                        .'<li><strong>Lokasi:</strong> Kota Anda (Tersedia Remote)</li>'
                        .'</ul>'
                        .'<p style="margin: 10px 0 0 0; font-size: 13px; color: #64748B;"><em>Ganti detail kontak di atas dengan informasi aktif Anda.</em></p>',
                    'has_button' => true,
                    'button_text' => 'Kontak & Kolaborasi',
                    'button_color' => self::PORTFOLIO_THEME_COLOR,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-paper-plane',
                ],
            ],
            [
                'kind' => 'divider',
                'type' => 'space',
                'size' => 16,
            ],
            [
                'kind' => 'social',
                'platforms' => [
                    'linkedin' => 'https://linkedin.com/in/nama-anda',
                    'instagram' => 'https://instagram.com/nama.anda',
                    'whatsapp' => 'https://wa.me/6281234567890',
                    'email' => 'mailto:halo@namaanda.com',
                ],
            ],
        ];
    }

    /**
     * Starter dummy blocks for the Product Sales / Marketing template.
     * Combines Text, Image, Divider, DigitalProduct (2-col storefront), and Social Media elements.
     *
     * @return array<int, array<string, mixed>>
     */
    private function marketingBlocks(): array
    {
        return [
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<div style="text-align: center; line-height: 1.6;">'
                        .'<p style="margin: 0 0 6px 0; font-size: 12px; font-weight: 700; color: #C2410C; letter-spacing: 0.06em;">TOKO RESMI • PRODUK DIGITAL</p>'
                        .'<p style="margin: 0 0 8px 0; font-size: 19px; font-weight: 700; color: #1C1917;">Solusi Praktis untuk [Target Pembeli Anda]</p>'
                        .'<p style="margin: 0; font-size: 14px; color: #57534E;">Pilih produk digital siap pakai di bawah ini. Akses dikirim otomatis setelah pembayaran terkonfirmasi.</p>'
                        .'</div>',
                    'has_button' => false,
                ],
            ],
            [
                'kind' => 'image',
                'asset' => self::MARKETING_PROMO_ASSET,
                'link_url' => null,
            ],
            [
                'kind' => 'divider',
                'type' => 'line',
                'size' => 16,
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<div style="text-align: center; line-height: 1.5;">'
                        .'<p style="margin: 0 0 4px 0; font-size: 16px; font-weight: 700; color: #1C1917;">Produk Unggulan</p>'
                        .'<p style="margin: 0; font-size: 13px; color: #57534E;">Edit judul, harga, stok, dan file produk contoh ini sesuai dagangan Anda.</p>'
                        .'</div>',
                    'has_button' => false,
                ],
            ],
            [
                'kind' => 'digital_product',
                'asset' => self::MARKETING_EBOOK_ASSET,
                'data' => [
                    'title' => '[Contoh] E-Book Panduan Jualan',
                    'description' => '<p>Materi praktis 60 halaman berisi langkah menyusun penawaran, menentukan harga, dan menutup penjualan lewat media sosial. Ganti deskripsi ini dengan detail produk Anda.</p>',
                    'price' => 79000,
                    'quantity' => 25,
                    'button_text' => 'Beli Sekarang',
                    'url' => 'https://example.com/contoh-ebook',
                ],
            ],
            [
                'kind' => 'digital_product',
                'asset' => self::MARKETING_TEMPLATE_ASSET,
                'data' => [
                    'title' => '[Contoh] Template Konten Promo',
                    'description' => '<p>Paket 30 template konten siap edit untuk jadwal promosi bulanan, peluncuran produk, dan testimoni pelanggan. Ganti tautan file dengan produk asli Anda.</p>',
                    'price' => 49000,
                    'quantity' => 50,
                    'button_text' => 'Beli Sekarang',
                    'url' => 'https://example.com/contoh-template',
                ],
            ],
            [
                'kind' => 'divider',
                'type' => 'space',
                'size' => 16,
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<ul style="margin: 0; padding-left: 18px; line-height: 1.75;">'
                        .'<li><strong>Akses Instan:</strong> Tautan file langsung aktif begitu pembayaran selesai.</li>'
                        .'<li><strong>Mudah Dipakai:</strong> Disusun rapi agar bisa langsung diterapkan tanpa belajar rumit.</li>'
                        .'<li><strong>Bantuan Admin:</strong> Jika file terkendala dibuka, tim kami siap bantu lewat WhatsApp.</li>'
                        .'</ul>',
                    'has_button' => true,
                    'button_text' => 'Kenapa Pilih Kami',
                    'button_color' => self::MARKETING_THEME_COLOR,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-shield-halved',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<ol style="margin: 0; padding-left: 18px; line-height: 1.75;">'
                        .'<li>Pilih produk yang Anda butuhkan lalu tekan tombol <strong>Beli Sekarang</strong>.</li>'
                        .'<li>Lengkapi email aktif dan selesaikan pembayaran melalui metode pilihan Anda.</li>'
                        .'<li>Buka email konfirmasi untuk langsung mengunduh atau mengakses produk.</li>'
                        .'</ol>',
                    'has_button' => true,
                    'button_text' => 'Cara Pemesanan',
                    'button_color' => self::MARKETING_DARK_ACCENT,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-cart-shopping',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 8px 0;"><strong>Apakah file bisa diakses lewat HP?</strong><br>Ya, seluruh materi dirancang agar nyaman dibuka di HP maupun laptop.</p>'
                        .'<p style="margin: 0 0 8px 0;"><strong>Bagaimana jika email akses belum masuk?</strong><br>Periksa folder spam terlebih dahulu, lalu hubungi admin dengan menyertakan nomor pesanan.</p>'
                        .'<p style="margin: 0;"><strong>Apakah tersedia paket bundle?</strong><br>Silakan hubungi kontak di bawah untuk penawaran bundling atau pesanan khusus.</p>',
                    'has_button' => true,
                    'button_text' => 'Pertanyaan Umum (FAQ)',
                    'button_color' => self::MARKETING_DARK_ACCENT,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-circle-question',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 8px 0;">Butuh rekomendasi produk atau kerja sama bisnis? Hubungi kami:</p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.75;">'
                        .'<li><strong>WhatsApp Admin:</strong> +62 812-3456-7890</li>'
                        .'<li><strong>Email:</strong> cs@tokoanda.com</li>'
                        .'<li><strong>Jam Layanan:</strong> Senin – Sabtu, 09.00 – 17.00 WIB</li>'
                        .'</ul>',
                    'has_button' => true,
                    'button_text' => 'Bantuan & Kontak Toko',
                    'button_color' => self::MARKETING_THEME_COLOR,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-headset',
                ],
            ],
            [
                'kind' => 'divider',
                'type' => 'line',
                'size' => 16,
            ],
            [
                'kind' => 'social',
                'platforms' => [
                    'whatsapp' => 'https://wa.me/6281234567890',
                    'instagram' => 'https://instagram.com/toko.anda',
                    'tiktok' => 'https://tiktok.com/@toko.anda',
                    'email' => 'mailto:cs@tokoanda.com',
                ],
            ],
        ];
    }

    /**
     * Starter dummy blocks for the Affiliate template.
     * Focuses on clickable recommendation visuals, curated referral links, vouchers, and disclosure.
     *
     * @return array<int, array<string, mixed>>
     */
    private function affiliateBlocks(): array
    {
        return [
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<div style="text-align: center; line-height: 1.6;">'
                        .'<p style="margin: 0 0 6px 0; font-size: 12px; font-weight: 700; color: #047857; letter-spacing: 0.06em;">KURASI &amp; REKOMENDASI PILIHAN</p>'
                        .'<p style="margin: 0 0 8px 0; font-size: 19px; font-weight: 700; color: #0F172A;">Daftar Produk Andalan [Nama Anda]</p>'
                        .'<p style="margin: 0; font-size: 14px; color: #475569;">Semua tautan di bawah ini mengarah ke toko resmi atau marketplace tepercaya. Ganti gambar dan link dengan tautan affiliate Anda.</p>'
                        .'</div>',
                    'has_button' => false,
                ],
            ],
            [
                'kind' => 'image',
                'asset' => self::AFFILIATE_PICKS_ASSET,
                'link_url' => 'https://example.com/rekomendasi-utama',
            ],
            [
                'kind' => 'divider',
                'type' => 'line',
                'size' => 16,
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 10px 0;"><strong>Rekomendasi gadget &amp; alat kerja (contoh):</strong></p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.75;">'
                        .'<li><strong>Stand Laptop Aluminium:</strong> Kokoh untuk meja kerja harian — <a href="https://example.com/produk-1" target="_blank" rel="noopener noreferrer" style="color: #047857; font-weight: 600;">Cek Produk</a></li>'
                        .'<li><strong>Keyboard Wireless Ringkas:</strong> Nyaman dipakai lama dan hemat ruang — <a href="https://example.com/produk-2" target="_blank" rel="noopener noreferrer" style="color: #047857; font-weight: 600;">Cek Produk</a></li>'
                        .'<li><strong>Charger GaN 65W:</strong> Satu kepala charger untuk HP dan laptop — <a href="https://example.com/produk-3" target="_blank" rel="noopener noreferrer" style="color: #047857; font-weight: 600;">Cek Produk</a></li>'
                        .'</ul>'
                        .'<p style="margin: 10px 0 0 0; font-size: 13px; color: #64748B;"><em>Ganti nama item dan tautan di atas dengan link referral Anda.</em></p>',
                    'has_button' => true,
                    'button_text' => 'Gadget & Produktivitas',
                    'button_color' => self::AFFILIATE_THEME_COLOR,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-laptop',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 10px 0;"><strong>Favorit harian &amp; setup meja (contoh):</strong></p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.75;">'
                        .'<li><strong>Lampu Monitor LED:</strong> Membantu mata tetap nyaman saat lembur — <a href="https://example.com/produk-4" target="_blank" rel="noopener noreferrer" style="color: #047857; font-weight: 600;">Cek Produk</a></li>'
                        .'<li><strong>Desk Mat Kulit Sintetis:</strong> Tampilan meja rapi dan mudah dibersihkan — <a href="https://example.com/produk-5" target="_blank" rel="noopener noreferrer" style="color: #047857; font-weight: 600;">Cek Produk</a></li>'
                        .'<li><strong>Tumbler Vacuum 600ml:</strong> Menjaga minuman dingin seharian — <a href="https://example.com/produk-6" target="_blank" rel="noopener noreferrer" style="color: #047857; font-weight: 600;">Cek Produk</a></li>'
                        .'</ul>',
                    'has_button' => true,
                    'button_text' => 'Setup Meja & Harian',
                    'button_color' => self::AFFILIATE_DARK_ACCENT,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-star',
                ],
            ],
            [
                'kind' => 'image',
                'asset' => self::AFFILIATE_DEALS_ASSET,
                'link_url' => 'https://example.com/kode-promo',
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 10px 0;"><strong>Kode voucher &amp; jadwal promo (contoh):</strong></p>'
                        .'<ul style="margin: 0; padding-left: 18px; line-height: 1.75;">'
                        .'<li><strong>KODECONTOH10:</strong> Potongan 10% untuk pembelian pertama di toko mitra.</li>'
                        .'<li><strong>Gratis Ongkir Akhir Bulan:</strong> Berlaku sesuai syarat minimum belanja.</li>'
                        .'<li><strong>Bundle Pilihan:</strong> Cek tautan di atas untuk halaman promo terbaru.</li>'
                        .'</ul>'
                        .'<p style="margin: 10px 0 0 0; font-size: 13px; color: #64748B;"><em>Perbarui masa berlaku promo secara berkala agar pengunjung tidak kecewa.</em></p>',
                    'has_button' => true,
                    'button_text' => 'Promo & Kode Voucher',
                    'button_color' => self::AFFILIATE_THEME_COLOR,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-tags',
                ],
            ],
            [
                'kind' => 'text',
                'data' => [
                    'content' => '<p style="margin: 0 0 8px 0;">Sebagian tautan pada halaman ini adalah <strong>link affiliate</strong>. Jika Anda membeli lewat tautan tersebut, saya mungkin menerima komisi kecil <strong>tanpa biaya tambahan</strong> bagi Anda.</p>'
                        .'<p style="margin: 0; font-size: 13px; color: #475569;">Tips: pastikan voucher gratis ongkir dan ulasan pembeli terbaru tetap dicek sebelum checkout.</p>',
                    'has_button' => true,
                    'button_text' => 'Transparansi & Cara Beli',
                    'button_color' => self::AFFILIATE_DARK_ACCENT,
                    'button_icon_type' => 'fontawesome',
                    'button_icon_emoji' => 'fas fa-circle-info',
                ],
            ],
            [
                'kind' => 'divider',
                'type' => 'space',
                'size' => 16,
            ],
            [
                'kind' => 'social',
                'platforms' => [
                    'tiktok' => 'https://tiktok.com/@kurasi.anda',
                    'instagram' => 'https://instagram.com/kurasi.anda',
                    'youtube' => 'https://youtube.com/@kurasianda',
                    'whatsapp' => 'https://wa.me/6281234567890',
                ],
            ],
        ];
    }
}
