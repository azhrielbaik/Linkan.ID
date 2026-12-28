<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('payout_transactions', 'payout_code')) {
                $table->string('payout_code', 40)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('payout_transactions', 'commission_percent')) {
                $table->decimal('commission_percent', 5, 2)->nullable()->after('commission');
            }
            if (! Schema::hasColumn('payout_transactions', 'reference_number')) {
                $table->string('reference_number', 120)->nullable()->after('status');
            }
            if (! Schema::hasColumn('payout_transactions', 'transfer_proof')) {
                $table->string('transfer_proof', 255)->nullable()->after('reference_number');
            }
            if (! Schema::hasColumn('payout_transactions', 'admin_notes')) {
                $table->text('admin_notes')->nullable()->after('rejection_reason');
            }
            if (! Schema::hasColumn('payout_transactions', 'processing_at')) {
                $table->timestamp('processing_at')->nullable()->after('processed_by');
            }
            if (! Schema::hasColumn('payout_transactions', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('processing_at');
            }
            if (! Schema::hasColumn('payout_transactions', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            }
        });

        Schema::table('platform_commissions', function (Blueprint $table) {
            if (! Schema::hasColumn('platform_commissions', 'payout_id')) {
                $table->foreignId('payout_id')
                    ->nullable()
                    ->unique()
                    ->after('id')
                    ->constrained('payout_transactions')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('platform_commissions', function (Blueprint $table) {
            if (Schema::hasColumn('platform_commissions', 'payout_id')) {
                $table->dropConstrainedForeignId('payout_id');
            }
        });

        Schema::table('payout_transactions', function (Blueprint $table) {
            $columns = array_filter([
                'payout_code',
                'commission_percent',
                'reference_number',
                'transfer_proof',
                'admin_notes',
                'processing_at',
                'completed_at',
                'cancelled_at',
            ], fn (string $column) => Schema::hasColumn('payout_transactions', $column));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};

