<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appearance_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appearance_id')->constrained('appearances')->cascadeOnDelete();
            $table->foreignId('digital_product_id')->constrained('digital_products')->cascadeOnDelete();
            $table->boolean('is_visible')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['appearance_id', 'digital_product_id']);
        });

        self::backfillFromBlocksOrder();
    }

    public function down(): void
    {
        Schema::dropIfExists('appearance_product');
    }

    /**
     * Idempotent backfill from appearances.blocks_order into appearance_product.
     * Skips malformed entries and orphan product IDs that do not exist.
     */
    public static function backfillFromBlocksOrder(): void
    {
        if (! Schema::hasTable('appearances') || ! Schema::hasTable('digital_products') || ! Schema::hasTable('appearance_product')) {
            return;
        }

        $validProductIds = DB::table('digital_products')
            ->whereNull('deleted_at')
            ->pluck('id')
            ->flip()
            ->all();

        if (empty($validProductIds)) {
            return;
        }

        $now = now();

        DB::table('appearances')
            ->select(['id', 'blocks_order'])
            ->orderBy('id')
            ->chunk(200, function ($appearances) use ($validProductIds, $now) {
                $rows = [];

                foreach ($appearances as $appearance) {
                    $blocks = self::parseBlocksOrder($appearance->blocks_order);
                    $seen = [];
                    $sortOrder = 0;

                    foreach ($blocks as $block) {
                        $block = trim((string) $block);
                        if (! str_starts_with($block, 'digitalproduct_')) {
                            continue;
                        }

                        $rawId = substr($block, strlen('digitalproduct_'));
                        if (! ctype_digit($rawId)) {
                            continue;
                        }

                        $productId = (int) $rawId;
                        if ($productId <= 0 || isset($seen[$productId]) || ! isset($validProductIds[$productId])) {
                            continue;
                        }

                        $seen[$productId] = true;
                        $rows[] = [
                            'appearance_id' => $appearance->id,
                            'digital_product_id' => $productId,
                            'is_visible' => true,
                            'sort_order' => $sortOrder++,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if (! empty($rows)) {
                    DB::table('appearance_product')->insertOrIgnore($rows);
                }
            });
    }

    /**
     * @return array<int, string>
     */
    private static function parseBlocksOrder(mixed $raw): array
    {
        if (empty($raw) || (! is_string($raw) && ! is_array($raw))) {
            return [];
        }

        if (is_array($raw)) {
            return array_values(array_filter(array_map('strval', $raw)));
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('strval', $decoded)));
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }
};

