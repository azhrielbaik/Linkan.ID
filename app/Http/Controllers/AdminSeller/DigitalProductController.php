<?php

namespace App\Http\Controllers\AdminSeller;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustDigitalProductStockRequest;
use App\Http\Requests\StoreDigitalProductRequest;
use App\Http\Requests\UpdateDigitalProductRequest;
use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Services\AdminSeller\DigitalProductService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DigitalProductController extends Controller
{
    protected $digitalProductService;

    public function __construct(DigitalProductService $digitalProductService)
    {
        $this->digitalProductService = $digitalProductService;
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        $productsQuery = DigitalProduct::where('user_id', $user->id)
            ->withCount('appearances')
            ->withAvg(['reviews as avg_rating' => fn ($query) => $query->where('is_visible', true)], 'rating')
            ->withCount(['reviews as reviews_count' => fn ($query) => $query->where('is_visible', true)])
            ->orderBy('created_at', 'desc');

        if ($request->query('filter') === 'unattached') {
            $productsQuery->doesntHave('appearances');
        }

        $products = $productsQuery->get();

        $micrositeCounts = $products->pluck('appearances_count', 'id')->all();

        $totalSales = (float) DB::table('transactions')
            ->join('digital_products', 'transactions.product_id', '=', 'digital_products.id')
            ->where('digital_products.user_id', $user->id)
            ->where('transactions.status', 'success')
            ->sum('transactions.total_price');

        $totalOrders = DB::table('transactions')
            ->join('digital_products', 'transactions.product_id', '=', 'digital_products.id')
            ->where('digital_products.user_id', $user->id)
            ->where('transactions.status', 'success')
            ->count();

        return view('admin_seller.features.digital-products.index', compact(
            'products', 'totalSales', 'totalOrders', 'micrositeCounts'
        ));
    }

    public function create()
    {
        $cleanDescription = old('description', '');
        if (! empty($cleanDescription)) {
            $cleanDescription = preg_replace('/\s*style\s*=\s*(["\']).*?\1/i', '', $cleanDescription);
            $cleanDescription = preg_replace('/<\/?span[^>]*>/i', '', $cleanDescription);
            $cleanDescription = preg_replace('/<\/?font[^>]*>/i', '', $cleanDescription);
        }
        $existingPhotos = [];
        $hasInitialPlatformFile = false;

        return view('admin_seller.features.digital-products.form', compact(
            'cleanDescription',
            'existingPhotos',
            'hasInitialPlatformFile'
        ));
    }

    public function store(StoreDigitalProductRequest $request)
    {
        $data = $request->only([
            'title', 'description', 'platform_type', 'platform_url',
            'button_text',
        ]);

        $data['price'] = $request->price_raw;
        $data = array_merge($data, $this->extractPricingAndScheduleData($request));
        if ($request->has('sale_price_raw')) {
            $data['sale_price'] = $request->filled('sale_price_raw') ? $request->sale_price_raw : null;
        }
        if ($request->has('has_quantity_limit')) {
            $hasLimit = $request->boolean('has_quantity_limit');
            $data['has_quantity_limit'] = $hasLimit;
            if (! $hasLimit) {
                $data['quantity'] = null;
            } elseif ($request->filled('quantity')) {
                $data['quantity'] = (int) $request->input('quantity');
            }
        }

        $photos = $request->file('photos') ?? $request->file('image');
        $platformFile = $request->file('platform_file');
        $preUploadedPath = $this->resolvePreUploadedDeliverablePath($request, $platformFile);
        if ($preUploadedPath !== null) {
            $data['platform_file'] = $preUploadedPath;
            $data['deliverable_url'] = $preUploadedPath;
        }

        $this->digitalProductService->storeProduct(
            $data,
            Auth::id(),
            $photos,
            $platformFile,
            $request->input('existing_media')
        );

        session()->flash('success', 'Produk digital berhasil ditambahkan!');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Produk digital berhasil ditambahkan!',
                'redirect' => route('admin.digital-products.index'),
            ]);
        }

        return redirect()->route('admin.digital-products.index');
    }

    public function edit($id)
    {
        $product = $this->digitalProductService->getProduct($id, Auth::id());

        $cleanDescription = old('description');
        if ($cleanDescription !== null) {
            $cleanDescription = preg_replace('/\s*style\s*=\s*(["\']).*?\1/i', '', $cleanDescription);
            $cleanDescription = preg_replace('/<\/?span[^>]*>/i', '', $cleanDescription);
            $cleanDescription = preg_replace('/<\/?font[^>]*>/i', '', $cleanDescription);
        } else {
            $cleanDescription = $product->clean_description ?? '';
        }

        $existingPhotos = $product->existing_photos_list ?? [];
        $oldExistingMedia = old('existing_media');
        if ($oldExistingMedia) {
            $decoded = json_decode($oldExistingMedia, true);
            if (is_array($decoded)) {
                $existingPhotos = $decoded;
            }
        }

        $hasInitialPlatformFile = $product->has_platform_file ?? false;

        return view('admin_seller.features.digital-products.form', compact(
            'product',
            'cleanDescription',
            'existingPhotos',
            'hasInitialPlatformFile'
        ));
    }

    public function show($id)
    {
        $user = Auth::user();
        $product = \App\Models\DigitalProduct::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        // Ambil review terbaru, hanya yang is_visible = true
        $reviews = \App\Models\ProductReview::where('product_id', $id)
            ->where('is_visible', true)
            ->orderBy('created_at', 'desc')
            ->get();

        // Hitung rata-rata rating
        $avgRating = $reviews->avg('rating') ?? 0;
        $reviewCount = $reviews->count();

        // Siapkan data gambar
        $images = [];
        $mediaFiles = is_string($product->media_files) ? json_decode($product->media_files, true) : $product->media_files;
        if (is_array($mediaFiles) && count($mediaFiles) > 0) {
            foreach ($mediaFiles as $media) {
                if (is_array($media)) {
                    if (isset($media['url']) || isset($media['path'])) {
                        $images[] = $media['url'] ?? $media['path'];
                    }
                } elseif (is_string($media)) {
                    $images[] = $media;
                }
            }
        }
        if (empty($images) && $product->image) {
            $images[] = $product->image;
        }

        $mainImage = count($images) > 0 ? resolveProductImageUrl($images[0]) : 'https://via.placeholder.com/600x600?text=No+Image';

        // Siapkan data harga
        $currentPrice = $product->sale_price ?: $product->price;
        $originalPrice = $product->sale_price ? $product->price : ($product->price * 1.2);

        // Siapkan statistik rating per bintang (5 ke 1)
        $ratingDistribution = [];
        for ($star = 5; $star >= 1; $star--) {
            $count = $reviews->where('rating', $star)->count();
            $ratingDistribution[$star] = [
                'count' => $count,
                'percent' => $reviewCount > 0 ? round(($count / $reviewCount) * 100) : 0,
            ];
        }

        $linkedMicrosites = $product->appearances()
            ->select('appearances.id', 'appearances.title', 'appearances.name', 'appearances.alias')
            ->get()
            ->map(function (Appearance $appearance) {
                $label = trim(strip_tags((string) ($appearance->title ?: $appearance->name ?: $appearance->alias)));

                return [
                    'id' => $appearance->id,
                    'label' => $label,
                    'alias' => $appearance->alias,
                    'is_visible' => (bool) ($appearance->pivot->is_visible ?? true),
                    'edit_url' => route('admin.microsites.index', ['mode' => 'edit', 'id' => $appearance->id]),
                ];
            })
            ->all();

        $stockLogs = $product->stockLogs()
            ->with('actor:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'stock_page')
            ->withQueryString();

        return view('admin_seller.features.digital-products.show', compact(
            'product',
            'user',
            'reviews',
            'avgRating',
            'reviewCount',
            'images',
            'mainImage',
            'currentPrice',
            'originalPrice',
            'ratingDistribution',
            'linkedMicrosites',
            'stockLogs'
        ));
    }

    public function update(UpdateDigitalProductRequest $request, $id)
    {
        $product = $this->digitalProductService->getProduct($id, Auth::id());

        $data = $request->only([
            'title', 'description', 'platform_type', 'platform_url',
            'button_text',
        ]);

        $data['price'] = $request->price_raw;
        $data = array_merge($data, $this->extractPricingAndScheduleData($request));
        if ($request->has('sale_price_raw')) {
            $data['sale_price'] = $request->filled('sale_price_raw') ? $request->sale_price_raw : null;
        }
        if ($request->has('has_quantity_limit')) {
            $hasLimit = $request->boolean('has_quantity_limit');
            $data['has_quantity_limit'] = $hasLimit;
            if (! $hasLimit) {
                $data['quantity'] = null;
            } elseif ($request->filled('quantity')) {
                $data['quantity'] = (int) $request->input('quantity');
            }
        }

        $photos = $request->file('photos') ?? $request->file('image');
        $platformFile = $request->file('platform_file');
        $preUploadedPath = $this->resolvePreUploadedDeliverablePath($request, $platformFile);
        if ($preUploadedPath !== null) {
            $data['platform_file'] = $preUploadedPath;
            $data['deliverable_url'] = $preUploadedPath;
        }

        $this->digitalProductService->updateProduct(
            $product,
            $data,
            $photos,
            $platformFile,
            $request->input('existing_media')
        );

        session()->flash('success', 'Produk berhasil diperbarui!');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Produk berhasil diperbarui!',
                'redirect' => route('admin.digital-products.index'),
            ]);
        }

        return redirect()->route('admin.digital-products.index');
    }

    public function destroy($id)
    {
        $user = Auth::user();
        $product = $this->digitalProductService->getProduct($id, $user->id);

        // Hapus dari blocks_order semua appearances milik user ini
        $appearances = \App\Models\Appearance::where('user_id', $user->id)->get();
        $key = 'digitalproduct_'.$product->id;
        foreach ($appearances as $appearance) {
            $appearance->removeBlock($key);
            $appearance->detachDigitalProductPivot($product->id);
        }

        $msg = $this->digitalProductService->deleteProduct($product);

        return redirect()->back()->with('success', $msg);
    }

    public function adjustStock(AdjustDigitalProductStockRequest $request, $id): JsonResponse
    {
        try {
            $result = $this->digitalProductService->adjustStockStandalone(
                (int) $id,
                (int) Auth::id(),
                $request->validated()
            );

            return response()->json($result);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Data stok tidak valid.',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    private function resolvePreUploadedDeliverablePath(Request $request, $platformFile): ?string
    {
        if ($request->input('platform_type') !== 'upload' || $platformFile || ! $request->filled('uploaded_deliverable_path')) {
            return null;
        }

        $path = (string) $request->input('uploaded_deliverable_path');
        if (! str_starts_with($path, 'digital_products/') || str_contains($path, '..') || ! Storage::disk('public')->exists($path)) {
            throw ValidationException::withMessages([
                'uploaded_deliverable_path' => 'File produk yang diunggah tidak valid atau tidak ditemukan.',
            ]);
        }

        return $path;
    }

    /**
     * Extract optional pricing type (Fixed/PWYW) and schedule fields only when present in the request.
     *
     * @return array<string, mixed>
     */
    private function extractPricingAndScheduleData($request): array
    {
        $extra = [];

        if ($request->has('pricing_type')) {
            $pricingType = $request->input('pricing_type') === 'pwyw' ? 'pwyw' : 'fixed';
            $extra['pricing_type'] = $pricingType;
            if ($pricingType === 'pwyw') {
                if ($request->has('price_min_raw') || $request->has('price_min')) {
                    $extra['price_min'] = $request->input('price_min_raw', $request->input('price_min'));
                }
                if ($request->has('price_max_raw') || $request->has('price_max')) {
                    $rawMax = $request->input('price_max_raw', $request->input('price_max'));
                    $extra['price_max'] = ($rawMax === '' || $rawMax === null) ? null : $rawMax;
                }
            }
        }

        if ($request->has('is_scheduled')) {
            $isScheduled = $request->boolean('is_scheduled');
            $extra['is_scheduled'] = $isScheduled;
            if (! $isScheduled) {
                $extra['start_time'] = null;
                $extra['end_time'] = null;
            } else {
                if ($request->has('start_time')) {
                    $extra['start_time'] = $request->filled('start_time') ? Carbon::parse($request->input('start_time')) : null;
                }
                if ($request->has('end_time')) {
                    $extra['end_time'] = $request->filled('end_time') ? Carbon::parse($request->input('end_time')) : null;
                }
            }
        }

        return $extra;
    }
}
