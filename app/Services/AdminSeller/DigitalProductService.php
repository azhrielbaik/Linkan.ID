<?php

namespace App\Services\AdminSeller;

use App\Models\DigitalProduct;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DigitalProductService
{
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

        if ($type === 'subtract') {
            if ($amount > $currentQuantity) {
                throw ValidationException::withMessages([
                    'stock_adjustment_amount' => "Pengurangan stok melebihi stok saat ini ({$currentQuantity}). Stok tidak boleh minus.",
                ]);
            }
            $nextQuantity = $currentQuantity - $amount;
        } else {
            if ($currentQuantity + $amount > 10000000) {
                throw ValidationException::withMessages([
                    'stock_adjustment_amount' => 'Total stok melebihi batas maksimal (10.000.000).',
                ]);
            }
            $nextQuantity = $currentQuantity + $amount;
        }

        $data['quantity'] = $nextQuantity;

        if ($currentQuantity === 0 && $nextQuantity > 0) {
            DB::table('notification_reads')
                ->where('user_id', $lockedProduct->user_id)
                ->where('notification_key', 'oos_'.$lockedProduct->id)
                ->delete();
        }

        return [
            'stock_before' => $currentQuantity,
            'stock_after' => $nextQuantity,
            'adjustment_type' => $type,
            'adjustment_amount' => $amount,
        ];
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
