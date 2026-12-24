<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Appearance extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'alias',
        'title',
        'banner',
        'profile_image',
        'name',
        'bio',
        'theme_color',
        'font_family',
        'background_color',
        'background_type',
        'profile_layout',
        'block_shape',
        'is_active',
        'instagram',
        'tiktok',
        'whatsapp',
        'blocks_order',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function save(array $options = []): bool
    {
        $shouldSyncPivot = ! $this->exists || $this->isDirty('blocks_order');
        $saved = parent::save($options);

        if ($saved && $shouldSyncPivot) {
            $this->syncDigitalProductsFromOrder($this->getBlocksOrderArray());
        }

        return $saved;
    }

    /**
     * Parse blocks_order into an array regardless of whether it's stored as JSON or comma-separated string.
     */
    public function getBlocksOrderArray(): array
    {
        $value = $this->attributes['blocks_order'] ?? null;
        if (empty($value)) {
            return [];
        }
        if (is_array($value)) {
            return array_values(array_filter($value));
        }
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return array_values(array_filter($decoded));
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $value))));
    }

    /**
     * Accessor for blocks_order_array.
     */
    public function getBlocksOrderArrayAttribute(): array
    {
        return $this->getBlocksOrderArray();
    }

    /**
     * Mutator tolerant to array, JSON, or comma-separated string input.
     */
    public function setBlocksOrderAttribute($value): void
    {
        if (empty($value)) {
            $this->attributes['blocks_order'] = null;

            return;
        }

        if (is_array($value)) {
            $this->attributes['blocks_order'] = implode(',', array_values(array_unique(array_filter($value))));

            return;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $this->attributes['blocks_order'] = implode(',', array_values(array_unique(array_filter($decoded))));

                return;
            }

            $items = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)))));
            $this->attributes['blocks_order'] = implode(',', $items);

            return;
        }

        $this->attributes['blocks_order'] = null;
    }

    /**
     * Append a block identifier to the end of blocks_order if not already present.
     */
    public function addBlock(string $blockIdentifier): void
    {
        $blocks = $this->getBlocksOrderArray();
        if (! in_array($blockIdentifier, $blocks, true)) {
            $blocks[] = $blockIdentifier;
            $this->blocks_order = $blocks;
            $this->save();
        }
    }

    /**
     * Remove a block identifier from blocks_order.
     */
    public function removeBlock(string $blockIdentifier): void
    {
        $blocks = array_values(array_filter($this->getBlocksOrderArray(), fn ($b) => $b !== $blockIdentifier));
        $this->blocks_order = $blocks;
        $this->save();
    }

    /**
     * Set a new order for blocks_order.
     */
    public function reorderBlocks(array $newOrder): void
    {
        $this->blocks_order = array_values(array_filter($newOrder));
        $this->save();
    }

    /**
     * Get IDs of digital products included in this microsite from blocks_order.
     *
     * @return array<int>
     */
    public function getDigitalProductIds(): array
    {
        $blocks = $this->getBlocksOrderArray();
        if (empty($blocks)) {
            return [];
        }

        $productIds = [];
        foreach ($blocks as $block) {
            $block = trim((string) $block);
            if (str_starts_with($block, 'digitalproduct_')) {
                $id = (int) str_replace('digitalproduct_', '', $block);
                if ($id > 0) {
                    $productIds[] = $id;
                }
            }
        }

        return array_values(array_unique($productIds));
    }

    /**
     * Accessor for the count of valid digital products in this microsite.
     */
    public function getDigitalProductsCountAttribute(): int
    {
        if (array_key_exists('digital_products_count', $this->attributes)) {
            return (int) $this->attributes['digital_products_count'];
        }

        $ids = $this->getDigitalProductIds();
        if (empty($ids)) {
            return 0;
        }

        return DigitalProduct::whereIn('id', $ids)->count();
    }

    /**
     * Digital products attached to this microsite via appearance_product pivot.
     */
    public function digitalProducts(): BelongsToMany
    {
        return $this->belongsToMany(DigitalProduct::class, 'appearance_product', 'appearance_id', 'digital_product_id')
            ->withPivot(['is_visible', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }

    /**
     * Ensure a digital product is attached in the pivot table without overwriting existing is_visible.
     */
    public function attachDigitalProductPivot(int $productId, ?int $sortOrder = null): void
    {
        if (! $this->exists || ! Schema::hasTable('appearance_product')) {
            return;
        }

        $exists = DB::table('appearance_product')
            ->where('appearance_id', $this->id)
            ->where('digital_product_id', $productId)
            ->exists();

        if ($exists) {
            if ($sortOrder !== null) {
                DB::table('appearance_product')
                    ->where('appearance_id', $this->id)
                    ->where('digital_product_id', $productId)
                    ->update(['sort_order' => $sortOrder, 'updated_at' => now()]);
            }

            return;
        }

        $productExists = DB::table('digital_products')
            ->where('id', $productId)
            ->whereNull('deleted_at')
            ->exists();

        if (! $productExists) {
            return;
        }

        $nextOrder = $sortOrder ?? ((int) DB::table('appearance_product')
            ->where('appearance_id', $this->id)
            ->max('sort_order') + 1);

        DB::table('appearance_product')->insertOrIgnore([
            'appearance_id' => $this->id,
            'digital_product_id' => $productId,
            'is_visible' => true,
            'sort_order' => $nextOrder,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Detach a digital product from this microsite's pivot table without deleting the master product.
     */
    public function detachDigitalProductPivot(int $productId): void
    {
        if (! $this->exists || ! Schema::hasTable('appearance_product')) {
            return;
        }

        DB::table('appearance_product')
            ->where('appearance_id', $this->id)
            ->where('digital_product_id', $productId)
            ->delete();
    }

    /**
     * Synchronize appearance_product rows from a blocks_order list while preserving existing is_visible flags.
     *
     * @param  array<int, string>  $blocksOrder
     */
    public function syncDigitalProductsFromOrder(array $blocksOrder): void
    {
        if (! $this->exists || ! Schema::hasTable('appearance_product')) {
            return;
        }

        $orderedIds = [];
        foreach ($blocksOrder as $block) {
            $block = trim((string) $block);
            if (! str_starts_with($block, 'digitalproduct_')) {
                continue;
            }

            $rawId = substr($block, strlen('digitalproduct_'));
            if (! ctype_digit($rawId)) {
                continue;
            }

            $productId = (int) $rawId;
            if ($productId > 0 && ! in_array($productId, $orderedIds, true)) {
                $orderedIds[] = $productId;
            }
        }

        if (empty($orderedIds) && $this->wasRecentlyCreated) {
            return;
        }

        $validIds = empty($orderedIds)
            ? []
            : DB::table('digital_products')
                ->whereIn('id', $orderedIds)
                ->whereNull('deleted_at')
                ->pluck('id')
                ->all();

        $validLookup = array_flip($validIds);
        $targetOrder = [];
        $sortOrder = 0;
        foreach ($orderedIds as $id) {
            if (isset($validLookup[$id])) {
                $targetOrder[$id] = $sortOrder++;
            }
        }

        $existingPivot = DB::table('appearance_product')
            ->where('appearance_id', $this->id)
            ->pluck('sort_order', 'digital_product_id')
            ->all();

        $now = now();
        $idsToDelete = array_diff(array_keys($existingPivot), array_keys($targetOrder));
        if (! empty($idsToDelete)) {
            DB::table('appearance_product')
                ->where('appearance_id', $this->id)
                ->whereIn('digital_product_id', $idsToDelete)
                ->delete();
        }

        $rowsToInsert = [];
        foreach ($targetOrder as $productId => $position) {
            if (! array_key_exists($productId, $existingPivot)) {
                $rowsToInsert[] = [
                    'appearance_id' => $this->id,
                    'digital_product_id' => $productId,
                    'is_visible' => true,
                    'sort_order' => $position,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            } elseif ((int) $existingPivot[$productId] !== $position) {
                DB::table('appearance_product')
                    ->where('appearance_id', $this->id)
                    ->where('digital_product_id', $productId)
                    ->update(['sort_order' => $position, 'updated_at' => $now]);
            }
        }

        if (! empty($rowsToInsert)) {
            DB::table('appearance_product')->insertOrIgnore($rowsToInsert);
        }
    }
}
