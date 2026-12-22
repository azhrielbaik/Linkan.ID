<?php

namespace App\Services\AdminSeller;

use App\Models\DigitalProduct;
use App\Models\ProductStockLog;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DigitalProductService
{
    /**
     * Format seller digital products for the microsite "Pilih dari Toko" picker.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPickerProductsForUser(int $userId): array
    {
        return DigitalProduct::where('user_id', $userId)
            ->select('id', 'title', 'price', 'pricing_type', 'price_min', 'image', 'media_files', 'has_quantity_limit', 'quantity')
            ->withCount('appearances')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (DigitalProduct $product) => $this->formatPickerProduct($product))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPickerProduct(DigitalProduct $product): array
    {
        $priceLabel = $product->pricing_type === 'fixed'
            ? 'Rp '.number_format($product->price, 0, ',', '.')
            : 'Mulai Rp '.number_format($product->price_min, 0, ',', '.');

        return [
            'id' => $product->id,
            'title' => $product->title,
            'price' => $priceLabel,
            'image' => $this->resolvePickerImageUrl($product),
            'has_quantity_limit' => $product->hasStockLimit(),
            'quantity' => $product->hasStockLimit() ? max(0, (int) ($product->quantity ?? 0)) : null,
            'microsite_count' => (int) ($product->appearances_count ?? 0),
        ];
    }

    private function resolvePickerImageUrl(DigitalProduct $product): ?string
    {
        $mediaFiles = is_string($product->media_files)
            ? json_decode($product->media_files, true)
            : $product->media_files;

        $path = (is_array($mediaFiles) && count($mediaFiles) > 0)
            ? ($mediaFiles[0]['url'] ?? $mediaFiles[0]['path'] ?? null)
            : $product->image;

        if (! $path) {
            return null;
        }

        return str_starts_with($path, 'http') ? $path : asset('storage/'.$path);
    }

    /**
     * Get a digital product belonging to the authenticated user.
     */
    public function getProduct(int $id, int $userId): DigitalProduct
    {
        return DigitalProduct::where('id', $id)
            ->where('user_id', $userId)
            ->firstOrFail();
    }

    /**
     * Store a new digital product.
     */
    public function storeProduct(array $data, int $userId, $imageFiles = null, $platformFile = null, $existingMedia = null): DigitalProduct
    {
        $data['user_id'] = $userId;

        $mediaFiles = [];

        // Normalize imageFiles to array
        $uploadedImages = [];
        if ($imageFiles instanceof \Illuminate\Http\UploadedFile) {
            $uploadedImages = [$imageFiles];
        } elseif (is_array($imageFiles)) {
            $uploadedImages = $imageFiles;
        }

        foreach ($uploadedImages as $file) {
            if ($file instanceof \Illuminate\Http\UploadedFile && $file->isValid()) {
                $path = $this->handleImageUpload($file);
                $mediaFiles[] = [
                    'url' => $path,
                    'path' => $path,
                    'type' => $file->getMimeType() ?: 'image/jpeg',
                ];
            }
        }

        if (count($mediaFiles) > 0) {
            $data['media_files'] = $mediaFiles;
            $data['image'] = $mediaFiles[0]['path'];
        }

        if ($data['platform_type'] === 'upload' && $platformFile) {
            $data['platform_file'] = $this->handleFileUpload($platformFile);
        }

        $createdProduct = DB::transaction(function () use ($data) {
            $product = DigitalProduct::create($data);

            ActivityLogger::log(
                'create_product',
                'Seller '.(Auth::user()->name ?? 'Seller')." menambahkan produk digital baru: '{$product->title}'.",
                ['product_id' => $product->id, 'title' => $product->title, 'price' => $product->price]
            );

            return $product;
        });

        return $createdProduct;
    }

    /**
     * Store a deliverable file uploaded from the microsite product editor.
     */
    public function storeDeliverableFile($file): string
    {
        return $this->handleFileUpload($file);
    }

    /**
     * Update an existing digital product.
     *
     * @param  array{type: string, amount: int}|null  $stockAdjustment
     */
    public function updateProduct(DigitalProduct $product, array $data, $imageFiles = null, $platformFile = null, $existingMedia = null, ?array $stockAdjustment = null): DigitalProduct
    {
        if (array_key_exists('platform_type', $data)) {
            if ($data['platform_type'] === 'upload' && $platformFile) {
                if ($product->platform_file) {
                    Storage::disk('public')->delete($product->platform_file);
                }
                $data['platform_file'] = $this->handleFileUpload($platformFile);
            } elseif ($data['platform_type'] === 'upload' && ! empty($data['platform_file']) && $data['platform_file'] !== $product->platform_file) {
                if ($product->platform_file) {
                    Storage::disk('public')->delete($product->platform_file);
                }
            } elseif ($data['platform_type'] !== 'upload') {
                if ($product->platform_file) {
                    Storage::disk('public')->delete($product->platform_file);
                    $data['platform_file'] = null;
                }
            }
        }

        // Handle media_files & existing photos
        $oldMediaFiles = is_string($product->media_files) ? json_decode($product->media_files, true) : ($product->media_files ?? []);
        if (! is_array($oldMediaFiles)) {
            $oldMediaFiles = [];
        }
        // If old media_files was empty but product has image, treat that image as an old media item
        if (empty($oldMediaFiles) && ! empty($product->image)) {
            $oldMediaFiles[] = [
                'url' => $product->image,
                'path' => $product->image,
                'type' => 'image/jpeg',
            ];
        }

        $mediaFiles = [];

        $normalizePath = function (?string $u): string {
            if (! $u) {
                return '';
            }
            $u = str_replace(url('/storage').'/', '', $u);
            $u = str_replace(asset('storage').'/', '', $u);
            $u = ltrim($u, '/');
            if (str_starts_with($u, 'storage/')) {
                $u = substr($u, 8);
            }

            return $u;
        };

        // Check which existing media were kept
        if ($existingMedia !== null) {
            $keptExisting = is_string($existingMedia) ? json_decode($existingMedia, true) : $existingMedia;
            if (is_array($keptExisting)) {
                $keptPaths = array_map(function ($item) use ($normalizePath) {
                    $raw = is_array($item) ? ($item['path'] ?? $item['url'] ?? '') : (string) $item;

                    return $normalizePath($raw);
                }, $keptExisting);

                foreach ($oldMediaFiles as $old) {
                    $oldNorm = $normalizePath($old['path'] ?? $old['url'] ?? '');
                    if (in_array($oldNorm, $keptPaths)) {
                        $mediaFiles[] = $old;
                    } elseif (! empty($old['path'])) {
                        Storage::disk('public')->delete($old['path']);
                    }
                }
            } else {
                // If existingMedia was explicitly sent as empty, delete all old files
                foreach ($oldMediaFiles as $old) {
                    if (! empty($old['path'])) {
                        Storage::disk('public')->delete($old['path']);
                    }
                }
            }
        } else {
            $mediaFiles = $oldMediaFiles;
        }

        // Upload any new images
        $uploadedImages = [];
        if ($imageFiles instanceof \Illuminate\Http\UploadedFile) {
            $uploadedImages = [$imageFiles];
        } elseif (is_array($imageFiles)) {
            $uploadedImages = $imageFiles;
        }

        foreach ($uploadedImages as $file) {
            if ($file instanceof \Illuminate\Http\UploadedFile && $file->isValid()) {
                $path = $this->handleImageUpload($file);
                $mediaFiles[] = [
                    'url' => $path,
                    'path' => $path,
                    'type' => $file->getMimeType() ?: 'image/jpeg',
                ];
            }
        }

        $data['media_files'] = $mediaFiles;
        $data['image'] = count($mediaFiles) > 0 ? $mediaFiles[0]['path'] : null;

        if ($product->verification_status === 'rejected') {
            $data['verification_status'] = 'pending';
            $data['rejection_reason'] = null;
        }

        DB::transaction(function () use ($product, $data, $stockAdjustment) {
            $logProperties = ['product_id' => $product->id, 'title' => $product->title];

            if (! empty($data['has_quantity_limit'])) {
                $lockedProduct = DigitalProduct::whereKey($product->id)->lockForUpdate()->first();
                if ($lockedProduct && $lockedProduct->hasStockLimit()) {
                    $logProperties = array_merge(
                        $logProperties,
                        $this->applyStockAdjustment($lockedProduct, $data, $stockAdjustment)
                    );
                }
            }

            $product->update($data);

            ActivityLogger::log(
                'update_product',
                'Seller '.(Auth::user()->name ?? 'Seller')." memperbarui informasi produk digital: '{$product->title}'.",
                $logProperties
            );
        });

        return $product;
    }

    /**
     * Delete a digital product.
     */
    public function deleteProduct(DigitalProduct $product): string
    {
        $productTitle = $product->title;
        $productId = $product->id;

        $msg = DB::transaction(function () use ($product, $productTitle, $productId) {
            if ($product->transactions()->exists()) {
                $product->delete();
                $msg = 'Produk berhasil dihapus (soft delete).';
            } else {
                $product->forceDelete();
                $msg = 'Produk berhasil dihapus secara permanen.';
            }

            ActivityLogger::log(
                'delete_product',
                'Seller '.(Auth::user()->name ?? 'Seller')." menghapus produk digital: '{$productTitle}'.",
                ['product_id' => $productId, 'title' => $productTitle]
            );

            return $msg;
        });

        return $msg;
    }

    /**
     * Build consistent stock status metadata for UI badges and API responses.
     *
     * @return array{status: string, label: string}
     */
    public function buildStockMeta(DigitalProduct $product): array
    {
        if (! $product->hasStockLimit()) {
            return ['status' => 'unlimited', 'label' => '∞ Tak Terbatas'];
        }

        $qty = max(0, (int) ($product->quantity ?? 0));
        if ($qty <= 0) {
            return ['status' => 'out_of_stock', 'label' => 'Stok Habis'];
        }

        if ($qty <= 5) {
            return ['status' => 'low_stock', 'label' => "Menipis: {$qty} pcs"];
        }

        return ['status' => 'in_stock', 'label' => "Stok: {$qty} pcs"];
    }

    /**
     * Standalone atomic stock adjustment used by the reusable "Atur Stok" modal.
     *
     * @param  array{has_quantity_limit?: bool|int|null, mode?: string|null, amount?: int|null, reason?: string|null}  $payload
     * @return array<string, mixed>
     */
    public function adjustStockStandalone(int $productId, int $userId, array $payload): array
    {
        return DB::transaction(function () use ($productId, $userId, $payload) {
            $lockedProduct = DigitalProduct::where('id', $productId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            $wasLimited = $lockedProduct->hasStockLimit();
            $stockBefore = $wasLimited ? max(0, (int) ($lockedProduct->quantity ?? 0)) : null;
            $nextLimited = array_key_exists('has_quantity_limit', $payload) && $payload['has_quantity_limit'] !== null
                ? (bool) $payload['has_quantity_limit']
                : $wasLimited;

            $reason = isset($payload['reason']) && trim((string) $payload['reason']) !== ''
                ? trim((string) $payload['reason'])
                : null;

            $mode = $payload['mode'] ?? ($nextLimited ? 'set' : null);
            $restockedFromZero = false;

            if (! $nextLimited) {
                $lockedProduct->update([
                    'has_quantity_limit' => false,
                    'quantity' => null,
                ]);
                $stockAfter = null;
                $delta = null;
                $mode = 'unlimited';

                $this->recordStockLog(
                    productId: $lockedProduct->id,
                    actorId: $userId,
                    type: ProductStockLog::TYPE_SET,
                    delta: 0,
                    beforeQty: $stockBefore,
                    afterQty: null,
                    reason: $reason ?? 'Diubah ke stok tak terbatas'
                );

                if ($wasLimited && $stockBefore === 0) {
                    $this->clearOutOfStockNotification($lockedProduct->user_id, $lockedProduct->id);
                    $restockedFromZero = true;
                }
            } else {
                $baseQty = $wasLimited ? ($stockBefore ?? 0) : 0;
                $effectiveMode = $wasLimited ? ($mode ?? 'set') : 'set';
                $amount = (int) ($payload['amount'] ?? 0);

                $stockAfter = $this->computeStockTransition($baseQty, $effectiveMode, $amount, 'amount');
                $delta = $wasLimited ? ($stockAfter - $baseQty) : $stockAfter;
                $mode = $effectiveMode;

                $lockedProduct->update([
                    'has_quantity_limit' => true,
                    'quantity' => $stockAfter,
                ]);

                $logType = match ($effectiveMode) {
                    'add' => ProductStockLog::TYPE_INCREMENT,
                    'subtract' => ProductStockLog::TYPE_DECREMENT,
                    default => ProductStockLog::TYPE_SET,
                };

                $this->recordStockLog(
                    productId: $lockedProduct->id,
                    actorId: $userId,
                    type: $logType,
                    delta: $delta,
                    beforeQty: $stockBefore,
                    afterQty: $stockAfter,
                    reason: $reason ?? ($wasLimited ? null : 'Batas stok diaktifkan')
                );

                if ($wasLimited && $stockBefore === 0 && $stockAfter > 0) {
                    $this->clearOutOfStockNotification($lockedProduct->user_id, $lockedProduct->id);
                    $restockedFromZero = true;
                }
            }

            $meta = $this->buildStockMeta($lockedProduct);

            ActivityLogger::log(
                'adjust_stock',
                'Seller '.(Auth::user()->name ?? 'Seller')." mengatur stok produk '{$lockedProduct->title}'.",
                [
                    'product_id' => $lockedProduct->id,
                    'title' => $lockedProduct->title,
                    'has_quantity_limit' => $nextLimited,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'delta' => $delta,
                    'mode' => $mode,
                    'reason' => $reason,
                ]
            );

            $message = match (true) {
                ! $nextLimited => 'Stok diubah menjadi Tak Terbatas.',
                $restockedFromZero => "Stok diperbarui (0 → {$stockAfter} pcs). Produk kembali dapat dibeli di Toko & semua microsite.",
                $wasLimited => "Stok berhasil diperbarui ({$stockBefore} → {$stockAfter} pcs).",
                default => "Batas stok diaktifkan ({$stockAfter} pcs).",
            };

            return [
                'success' => true,
                'product_id' => $lockedProduct->id,
                'has_quantity_limit' => $nextLimited,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'delta' => $delta,
                'mode' => $mode,
                'status' => $meta['status'],
                'label' => $meta['label'],
                'restocked_from_zero' => $restockedFromZero,
                'message' => $message,
            ];
        });
    }

    /**
     * Apply an atomic stock adjustment using the locked database quantity as source of truth.
     *
     * @param  array{type: string, amount: int}|null  $stockAdjustment
     * @return array<string, int|string>
     */
    private function applyStockAdjustment(DigitalProduct $lockedProduct, array &$data, ?array $stockAdjustment): array
    {
        $currentQuantity = max(0, (int) ($lockedProduct->quantity ?? 0));

        // Saat mode edit produk yang sudah memiliki stok, abaikan overwrite langsung jika tidak ada adjustment
        if ($stockAdjustment === null) {
            $data['quantity'] = $currentQuantity;

            return [];
        }

        $type = $stockAdjustment['type'];
        $amount = max(0, (int) $stockAdjustment['amount']);

        if ($amount === 0) {
            $data['quantity'] = $currentQuantity;

            return [];
        }

        $nextQuantity = $this->computeStockTransition($currentQuantity, $type, $amount, 'stock_adjustment_amount');
        $data['quantity'] = $nextQuantity;

        $logType = $type === 'subtract' ? ProductStockLog::TYPE_DECREMENT : ProductStockLog::TYPE_INCREMENT;
        $this->recordStockLog(
            productId: $lockedProduct->id,
            actorId: Auth::id(),
            type: $logType,
            delta: $nextQuantity - $currentQuantity,
            beforeQty: $currentQuantity,
            afterQty: $nextQuantity,
            reason: 'Penyesuaian stok dari edit produk'
        );

        if ($currentQuantity === 0 && $nextQuantity > 0) {
            $this->clearOutOfStockNotification($lockedProduct->user_id, $lockedProduct->id);
        }

        return [
            'stock_before' => $currentQuantity,
            'stock_after' => $nextQuantity,
            'adjustment_type' => $type,
            'adjustment_amount' => $amount,
        ];
    }

    private function computeStockTransition(int $currentQuantity, string $mode, int $amount, string $errorField): int
    {
        if ($amount < 0) {
            throw ValidationException::withMessages([
                $errorField => 'Jumlah stok tidak boleh negatif.',
            ]);
        }

        if ($mode === 'subtract') {
            if ($amount > $currentQuantity) {
                throw ValidationException::withMessages([
                    $errorField => "Pengurangan stok melebihi stok saat ini ({$currentQuantity}). Stok tidak boleh minus.",
                ]);
            }

            return $currentQuantity - $amount;
        }

        if ($mode === 'set') {
            if ($amount > 10000000) {
                throw ValidationException::withMessages([
                    $errorField => 'Total stok melebihi batas maksimal (10.000.000).',
                ]);
            }

            return $amount;
        }

        if ($currentQuantity + $amount > 10000000) {
            throw ValidationException::withMessages([
                $errorField => 'Total stok melebihi batas maksimal (10.000.000).',
            ]);
        }

        return $currentQuantity + $amount;
    }

    private function recordStockLog(
        int $productId,
        ?int $actorId,
        string $type,
        int $delta,
        ?int $beforeQty,
        ?int $afterQty,
        ?string $reason = null,
        ?string $referenceId = null
    ): void {
        ProductStockLog::create([
            'product_id' => $productId,
            'actor_id' => $actorId,
            'type' => $type,
            'delta' => $delta,
            'before_qty' => $beforeQty,
            'after_qty' => $afterQty,
            'reason' => $reason,
            'reference_id' => $referenceId,
            'created_at' => now(),
        ]);
    }

    private function clearOutOfStockNotification(int $userId, int $productId): void
    {
        DB::table('notification_reads')
            ->where('user_id', $userId)
            ->where('notification_key', 'oos_'.$productId)
            ->delete();
    }

    private function handleImageUpload($file): string
    {
        $filename = 'product_images/'.time().'_'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'.webp';

        $image = \Intervention\Image\ImageManager::gd()->read($file)
            ->scaleDown(width: 1200);

        $encoded = $image->toWebp(80);

        Storage::disk('public')->put($filename, (string) $encoded);

        return $filename;
    }

    private function handleFileUpload($file): string
    {
        $filename = time().'_'.Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'.'.$file->getClientOriginalExtension();

        return $file->storeAs('digital_products', $filename, 'public');
    }
}
