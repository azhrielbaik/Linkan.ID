<?php

namespace App\Http\Controllers;

use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\DividerElement;
use App\Models\ImageElement;
use App\Models\Shortlink;
use App\Models\SocialMediaElement;
use App\Models\TextElement;
use App\Models\VideoElement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MicrositeController extends Controller
{
    private const RESERVED_ALIASES = [
        'login',
        'register',
        'logout',
        'checkout',
        'product',
        'bantuan',
        'review',
        'pricing',
        'faq',
        'about',
        'contact',
        'forgot-password',
        'verify-otp',
        'create-new-password',
        'password-reset-success',
        'admin',
        'platform-admin',
        'auth',
        'lang',
        'track-click',
        'midtrans',
        'p',
        'up',
        'id',
        'en',
    ];

    public function index(Request $request)
    {
        $user = auth()->user();
        $viewMode = $request->query('mode', 'gallery'); // 'gallery' or 'edit'

        $allDigitalProducts = DigitalProduct::where('user_id', $user->id)->latest()->get();
        $totalProducts = $allDigitalProducts->where('is_active', 1)->where('verification_status', 'approved')->count();

        // Mode Gallery: Tampilkan semua microsite
        if ($viewMode == 'gallery') {
            $digitalProducts = $allDigitalProducts;
            $appearances = Appearance::where('user_id', $user->id)->latest()->get();

            // Precalculate accurate product count for each microsite without extra DB queries
            $existingProductIds = $allDigitalProducts->pluck('id')->flip()->all();
            foreach ($appearances as $app) {
                $appProductIds = $app->getDigitalProductIds();
                $validCount = 0;
                foreach ($appProductIds as $pId) {
                    if (isset($existingProductIds[$pId])) {
                        $validCount++;
                    }
                }
                $app->digital_products_count = $validCount;
            }

            // Total page views per alias
            $viewsData = DB::table('link_views')
                ->select('link_id', DB::raw('count(*) as total'))
                ->where('user_id', $user->id)
                ->groupBy('link_id')
                ->pluck('total', 'link_id');

            return view('admin_seller.features.microsites.index', compact(
                'digitalProducts',
                'appearances',
                'viewsData',
                'totalProducts',
                'viewMode'
            ));
        }

        // Mode Edit: Harus ada ID microsite
        $appearanceId = $request->query('id');
        if (! $appearanceId) {
            return redirect()->route('admin.microsites.index', ['mode' => 'gallery'])->with('error', 'Pilih microsite yang ingin diedit.');
        }

        $appearance = Appearance::where('user_id', $user->id)->findOrFail($appearanceId);

        $blocksOrder = $appearance->getBlocksOrderArray();
        $productIds = [];
        foreach ($blocksOrder as $block) {
            if (str_starts_with($block, 'digitalproduct_')) {
                $productIds[] = str_replace('digitalproduct_', '', $block);
            }
        }

        $digitalProducts = $allDigitalProducts->whereIn('id', $productIds);

        $imageElements = ImageElement::where('appearance_id', $appearance->id)->get()->map(function ($el) {
            $el->type = 'image';

            return $el;
        });
        $dividerElements = DividerElement::where('appearance_id', $appearance->id)->get()->map(function ($el) {
            $el->type = 'divider';

            return $el;
        });
        $textElements = TextElement::where('appearance_id', $appearance->id)->get()->map(function ($el) {
            $el->type = 'text';

            return $el;
        });
        $videoElements = VideoElement::where('appearance_id', $appearance->id)->get()->map(function ($el) {
            $el->type = 'video';

            return $el;
        });
        $socialMediaElements = SocialMediaElement::where('appearance_id', $appearance->id)->get()->map(function ($el) {
            $el->type = 'social';

            return $el;
        });

        $digitalProducts = $digitalProducts->map(function ($el) {
            $el->type = 'digitalproduct';

            return $el;
        });

        $allElements = collect()
            ->concat($imageElements)
            ->concat($dividerElements)
            ->concat($textElements)
            ->concat($videoElements)
            ->concat($socialMediaElements)
            ->concat($digitalProducts);

        $allElements = $allElements->sortBy(function ($element) use ($blocksOrder) {
            $key = $element->type.'_'.$element->id;
            $pos = array_search($key, $blocksOrder);

            return $pos !== false ? $pos : 9999;
        })->values();

        // Ambil semua produk digital milik user untuk fitur "Pilih dari Toko"
        $existingProducts = DigitalProduct::where('user_id', $user->id)
            ->select('id', 'title', 'price', 'pricing_type', 'price_min', 'image', 'media_files')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($p) {
                // Resolve URL gambar untuk preview di picker
                $image = null;
                $mediaFiles = is_string($p->media_files) ? json_decode($p->media_files, true) : $p->media_files;
                if (is_array($mediaFiles) && count($mediaFiles) > 0) {
                    $url = $mediaFiles[0]['url'] ?? $mediaFiles[0]['path'] ?? null;
                    if ($url) {
                        $image = str_starts_with($url, 'http') ? $url : asset('storage/'.$url);
                    }
                } elseif ($p->image) {
                    $image = str_starts_with($p->image, 'http') ? $p->image : asset('storage/'.$p->image);
                }

                return [
                    'id' => $p->id,
                    'title' => $p->title,
                    'price' => $p->pricing_type === 'fixed'
                        ? 'Rp '.number_format($p->price, 0, ',', '.')
                        : 'Mulai Rp '.number_format($p->price_min, 0, ',', '.'),
                    'image' => $image,
                ];
            });

        return view('admin_seller.features.microsites.index', compact(
            'digitalProducts',
            'appearance',
            'imageElements',
            'dividerElements',
            'textElements',
            'videoElements',
            'socialMediaElements',
            'allElements',
            'totalProducts',
            'viewMode',
            'existingProducts'
        ));
    }

    public function checkAlias(Request $request): JsonResponse
    {
        $availability = $this->evaluateAliasAvailability((string) $request->query('alias', ''));

        return response()->json($availability);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $normalizedAlias = strtolower(trim((string) $request->input('alias', '')));
        $request->merge(['alias' => $normalizedAlias]);

        $request->validate([
            'title' => 'required|string|max:255',
            'alias' => ['required', 'string', 'max:12', 'regex:/^[a-z0-9-]+$/'],
            'purpose' => 'required|string|in:portofolio,marketing,affiliate,lainnya',
            'bio' => 'nullable|string|max:1000',
        ], [
            'alias.required' => 'Alamat microsite wajib diisi.',
            'alias.max' => 'Alamat microsite maksimal 12 karakter.',
            'alias.regex' => 'Alamat microsite hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
        ]);

        $availability = $this->evaluateAliasAvailability($normalizedAlias);
        if (! $availability['available']) {
            return back()
                ->withInput()
                ->withErrors(['alias' => $availability['message']]);
        }

        $themeColors = [
            'portofolio' => '#2563EB',
            'marketing' => '#FF9040',
            'affiliate' => '#059669',
            'lainnya' => '#7C3AED',
        ];

        $themeColor = $themeColors[$request->purpose] ?? '#FF9040';

        // Selalu buat microsite baru
        $appearance = new Appearance;
        $appearance->user_id = $user->id;
        $appearance->title = $request->title;
        $appearance->alias = $availability['alias'];
        $appearance->name = $user->name; // Default profile name
        $appearance->bio = $request->bio;
        $appearance->theme_color = $themeColor;
        $appearance->save();

        return redirect()->route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id])
            ->with('success', 'Microsite baru "'.$request->title.'" berhasil dibuat! Alamat Anda sekarang: linkan.id/'.$appearance->alias);
    }

    /**
     * Evaluate whether a microsite alias is valid and unique across microsites and shortlinks.
     *
     * @return array{available: bool, alias: string, message: string}
     */
    private function evaluateAliasAvailability(string $rawAlias): array
    {
        $alias = strtolower(trim($rawAlias));

        if ($alias === '') {
            return [
                'available' => false,
                'alias' => $alias,
                'message' => 'Alamat microsite wajib diisi.',
            ];
        }

        if (strlen($alias) > 12) {
            return [
                'available' => false,
                'alias' => $alias,
                'message' => 'Alamat microsite maksimal 12 karakter.',
            ];
        }

        if (! preg_match('/^[a-z0-9-]+$/', $alias)) {
            return [
                'available' => false,
                'alias' => $alias,
                'message' => 'Hanya boleh huruf kecil, angka, dan tanda hubung (-).',
            ];
        }

        if (in_array($alias, self::RESERVED_ALIASES, true)) {
            return [
                'available' => false,
                'alias' => $alias,
                'message' => 'Alamat "linkan.id/'.$alias.'" tidak dapat digunakan karena merupakan alamat sistem.',
            ];
        }

        if (Appearance::whereRaw('LOWER(alias) = ?', [$alias])->exists()) {
            return [
                'available' => false,
                'alias' => $alias,
                'message' => 'Alamat microsite "linkan.id/'.$alias.'" sudah digunakan. Silakan pilih alamat lain.',
            ];
        }

        if (Shortlink::whereRaw('LOWER(slug) = ?', [$alias])->exists()) {
            return [
                'available' => false,
                'alias' => $alias,
                'message' => 'Alamat "linkan.id/'.$alias.'" sudah digunakan oleh shortlink. Silakan pilih alamat lain.',
            ];
        }

        return [
            'available' => true,
            'alias' => $alias,
            'message' => 'Alamat microsite "linkan.id/'.$alias.'" tersedia.',
        ];
    }

    public function destroy($id)
    {
        $user = auth()->user();
        $appearance = Appearance::where('user_id', $user->id)->findOrFail($id);

        $title = $appearance->title ?? $appearance->name;

        // Clean up digital products associated with this microsite
        $blocksOrder = $appearance->getBlocksOrderArray();
        foreach ($blocksOrder as $block) {
            if (str_starts_with($block, 'digitalproduct_')) {
                $productId = str_replace('digitalproduct_', '', $block);
                $product = DigitalProduct::where('id', $productId)->where('user_id', $user->id)->first();
                if ($product) {
                    if ($product->media_files) {
                        $mediaFiles = is_string($product->media_files) ? json_decode($product->media_files, true) : $product->media_files;
                        if (is_array($mediaFiles)) {
                            foreach ($mediaFiles as $media) {
                                if (isset($media['path'])) {
                                    Storage::disk('public')->delete($media['path']);
                                }
                            }
                        }
                    }
                    if ($product->deliverable_type === 'upload' && $product->deliverable_url) {
                        Storage::disk('public')->delete($product->deliverable_url);
                    }
                    $product->delete();
                }
            }
        }

        $appearance->delete();

        return redirect()->route('admin.microsites.index', ['mode' => 'gallery'])
            ->with('success', 'Microsite "'.$title.'" berhasil dihapus.');
    }
}
