<?php

namespace App\Http\Controllers\AdminSeller\Microsite;

use App\Http\Controllers\Controller;
use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Services\AdminSeller\DigitalProductService;
use App\Services\AdminSeller\MicrositeElementManager;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DigitalProductElementController extends Controller
{
    public function __construct(
        protected DigitalProductService $digitalProductService,
        protected MicrositeElementManager $elementManager
    ) {}

    public function availableProducts(Request $request)
    {
        $request->validate([
            'appearance_id' => 'nullable|integer',
        ]);

        $user = $request->user();
        $products = $this->digitalProductService->getPickerProductsForUser((int) $user->id);

        if (! $request->filled('appearance_id')) {
            return response()->json([
                'success' => true,
                'products' => $products,
                'pinned_ids' => [],
                'blocks_order' => '',
            ]);
        }

        $appearance = Appearance::where('id', (int) $request->input('appearance_id'))
            ->where('user_id', $user->id)
            ->first();

        if (! $appearance) {
            return response()->json([
                'success' => false,
                'message' => 'Microsite tidak ditemukan.',
            ], 404);
        }

        $pinnedIds = $appearance->digitalProducts()
            ->pluck('digital_products.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'products' => $products,
            'pinned_ids' => $pinnedIds,
            'blocks_order' => (string) ($appearance->blocks_order ?? ''),
        ]);
    }

    public function uploadDeliverable(Request $request)
    {
        $request->validate([
            'deliverable_file' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png,zip,rar|max:51200',
        ], [
            'deliverable_file.required' => 'Pilih file produk terlebih dahulu.',
            'deliverable_file.mimes' => 'Format file harus PDF, DOC, DOCX, JPG, PNG, ZIP, atau RAR.',
            'deliverable_file.max' => 'Ukuran file produk maksimal 50 MB.',
        ]);

        $file = $request->file('deliverable_file');
        $storedPath = $this->digitalProductService->storeDeliverableFile($file);

        return response()->json([
            'success' => true,
            'path' => $storedPath,
            'filename' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'element_id' => 'nullable|integer',
            'quantity_min' => 'nullable|integer|min:1',
            'quantity_max' => ['nullable', 'regex:/^[0-9]+$/', 'integer', 'min:0', 'max:10000000'],
            'stock_adjustment_type' => ['nullable', 'in:add,subtract'],
            'stock_adjustment_amount' => ['nullable', 'regex:/^[0-9]+$/', 'integer', 'min:0', 'max:1000000'],
        ], [
            'quantity_max.regex' => 'Stok awal hanya boleh berisi angka (0–9) tanpa simbol.',
            'quantity_max.integer' => 'Stok awal hanya boleh berisi angka (0–9) tanpa simbol.',
            'quantity_max.min' => 'Stok awal tidak boleh kurang dari 0.',
            'quantity_max.max' => 'Stok awal maksimal 10.000.000.',
            'stock_adjustment_type.in' => 'Jenis perubahan stok tidak valid.',
            'stock_adjustment_amount.regex' => 'Jumlah perubahan stok hanya boleh berisi angka (0–9) tanpa simbol.',
            'stock_adjustment_amount.integer' => 'Jumlah perubahan stok hanya boleh berisi angka (0–9) tanpa simbol.',
            'stock_adjustment_amount.min' => 'Jumlah perubahan stok tidak boleh kurang dari 0.',
            'stock_adjustment_amount.max' => 'Jumlah perubahan stok maksimal 1.000.000.',
        ]);

        $user = $request->user();

        // Extract and map data fields
        $pricingType = $request->pricing_type ?? 'fixed';
        $price = $pricingType === 'fixed' ? ($request->price_fixed ?? 0) : 0;

        $hasQtyLimit = ($request->has_quantity_limit === 'true' || $request->has_quantity_limit == 1);
        $quantityValue = $hasQtyLimit
            ? ($request->filled('quantity_max') ? (int) $request->input('quantity_max') : 0)
            : null;
        $stockAdjustment = null;
        if ($hasQtyLimit && $request->filled('stock_adjustment_type')) {
            $stockAdjustment = [
                'type' => (string) $request->input('stock_adjustment_type'),
                'amount' => $request->filled('stock_adjustment_amount') ? (int) $request->input('stock_adjustment_amount') : 0,
            ];
        }
        $isScheduled = ($request->is_scheduled === 'true' || $request->is_scheduled == 1);

        $deliverableType = $request->deliverable_type ?? $request->platform_type ?? 'link';
        $deliverableUrl = $request->deliverable_url ?? $request->platform_url;

        $data = [
            'title' => $request->title,
            'description' => $request->description,
            'pricing_type' => $pricingType,
            'price' => $price,
            'price_min' => $request->price_min,
            'price_max' => $request->price_max,
            'has_quantity_limit' => $hasQtyLimit,
            'quantity' => $quantityValue,
            'quantity_min' => $request->quantity_min ?? 1,
            'is_scheduled' => $isScheduled,
            'start_time' => ($isScheduled && $request->start_time) ? Carbon::parse($request->start_time) : null,
            'end_time' => ($isScheduled && $request->end_time) ? Carbon::parse($request->end_time) : null,
            'deliverable_type' => $deliverableType,
            'platform_type' => $deliverableType,
            'deliverable_url' => $deliverableUrl,
            'platform_url' => $deliverableUrl,
            'button_text' => 'Beli Sekarang',
        ];

        if ($request->filled('element_id')) {
            if ($request->has('sale_price')) {
                $data['sale_price'] = $request->filled('sale_price') ? $request->input('sale_price') : null;
            } elseif ($request->has('sale_price_raw')) {
                $data['sale_price'] = $request->filled('sale_price_raw') ? $request->input('sale_price_raw') : null;
            }
        } else {
            $data['sale_price'] = $request->filled('sale_price')
                ? $request->input('sale_price')
                : ($request->filled('sale_price_raw') ? $request->input('sale_price_raw') : null);
        }

        // Collect uploaded images (either as photos/image array or media_$i)
        $imageFiles = [];
        if ($request->hasFile('photos')) {
            $imageFiles = is_array($request->file('photos')) ? $request->file('photos') : [$request->file('photos')];
        } elseif ($request->hasFile('image')) {
            $imageFiles = [$request->file('image')];
        }

        if ($request->has('media_count')) {
            $count = (int) $request->media_count;
            for ($i = 0; $i < $count; $i++) {
                if ($request->hasFile("media_$i")) {
                    $imageFiles[] = $request->file("media_$i");
                }
            }
        }

        $platformFile = $request->file('deliverable_file') ?? $request->file('platform_file');

        if ($deliverableType === 'upload' && ! $platformFile && $request->filled('uploaded_deliverable_path')) {
            $uploadedPath = (string) $request->input('uploaded_deliverable_path');
            if (! $this->isValidUploadedDeliverablePath($uploadedPath)) {
                throw ValidationException::withMessages([
                    'uploaded_deliverable_path' => 'File produk yang diunggah tidak valid atau tidak ditemukan.',
                ]);
            }
            $data['platform_file'] = $uploadedPath;
            $data['deliverable_url'] = $uploadedPath;
        }

        try {
            if ($request->element_id) {
                $product = $this->digitalProductService->getProduct((int) $request->element_id, $user->id);
                $digitalProduct = $this->digitalProductService->updateProduct(
                    $product,
                    $data,
                    $imageFiles,
                    $platformFile,
                    $request->input('existing_media'),
                    $stockAdjustment
                );
            } else {
                $digitalProduct = $this->digitalProductService->storeProduct(
                    $data,
                    $user->id,
                    $imageFiles,
                    $platformFile,
                    $request->input('existing_media')
                );

                if ($request->filled('appearance_id')) {
                    $appearance = Appearance::where('id', $request->appearance_id)
                        ->where('user_id', $user->id)
                        ->first();
                    if ($appearance) {
                        $appearance->addBlock('digitalproduct_'.$digitalProduct->id);
                        $appearance->attachDigitalProductPivot($digitalProduct->id);
                    }
                }
            }

            return response()->json([
                'success' => true,
                'id' => $digitalProduct->id,
                'title' => $digitalProduct->title,
                'has_quantity_limit' => $digitalProduct->hasStockLimit(),
                'quantity' => $digitalProduct->quantity,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Gagal menyimpan produk digital element: '.$e->getMessage(), [
                'exception' => $e,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan produk: '.$e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        $appearanceId = $request->input('appearance_id') ?? $request->query('appearance_id');

        $success = $this->elementManager->destroy('digitalproduct', (int) $id, (int) $user->id, $appearanceId ? (int) $appearanceId : null);

        if (! $success) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dihapus dari microsite ini.',
        ]);
    }

    public function pinExisting(Request $request)
    {
        $request->validate([
            'product_id' => 'required|integer',
            'appearance_id' => 'required|integer',
        ]);

        $user = $request->user();

        $product = DigitalProduct::where('id', $request->product_id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $appearance = Appearance::where('id', $request->appearance_id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $key = 'digitalproduct_'.$product->id;
        if (in_array($key, $appearance->getBlocksOrderArray(), true)) {
            return response()->json([
                'success' => false,
                'message' => 'Produk ini sudah ada di microsite Anda.',
            ], 409);
        }

        $appearance->addBlock($key);
        $appearance->attachDigitalProductPivot($product->id);

        return response()->json([
            'success' => true,
            'id' => $product->id,
            'title' => $product->title,
        ]);
    }

    private function isValidUploadedDeliverablePath(string $path): bool
    {
        if (! str_starts_with($path, 'digital_products/') || str_contains($path, '..')) {
            return false;
        }

        return Storage::disk('public')->exists($path);
    }
}
