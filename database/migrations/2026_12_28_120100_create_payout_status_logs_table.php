<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payout_id')->constrained('payout_transactions')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 50)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['payout_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_status_logs');
    }
};

