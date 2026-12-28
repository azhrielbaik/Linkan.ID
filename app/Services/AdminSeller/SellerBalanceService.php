<?php

namespace App\Services\AdminSeller;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for seller balance calculations across
 * Admin Seller dashboard, Payout module, and Platform Admin disputes.
 *
 * Read operations never mutate users.balance.
 * Use syncCachedBalance() only inside write transactions.
 */
class SellerBalanceService
{
    /**
     * Calculate full seller balance breakdown without modifying database state.
     *
     * @return array{
     *     total_earnings: float,
     *     total_withdrawn: float,
     *     total_settled_payout: float,
     *     total_held_payout: float,
     *     frozen_dispute_amount: float,
     *     available_balance: float
     * }
     */
    public function getBreakdown(int $sellerId): array
    {
        $totalEarnings = (float) DB::table('transactions')
            ->join('digital_products', 'transactions.product_id', '=', 'digital_products.id')
            ->where('digital_products.user_id', $sellerId)
            ->whereIn('transactions.status', ['success', 'disputed'])
            ->sum('transactions.total_price');

        $payoutStats = DB::table('payout_transactions')
            ->where('user_id', $sellerId)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status IN ('approved', 'completed') THEN amount ELSE 0 END), 0) as total_withdrawn,
                COALESCE(SUM(CASE WHEN status IN ('approved', 'completed') THEN COALESCE(gross_amount, amount) ELSE 0 END), 0) as total_settled_payout,
                COALESCE(SUM(CASE WHEN status IN ('pending', 'processing', 'on_hold') THEN COALESCE(gross_amount, amount) ELSE 0 END), 0) as total_held_payout
            ")
            ->first();

        $totalWithdrawn = (float) ($payoutStats->total_withdrawn ?? 0);
        $totalSettledPayout = (float) ($payoutStats->total_settled_payout ?? 0);
        $totalHeldPayout = (float) ($payoutStats->total_held_payout ?? 0);
        $frozenDisputeAmount = $this->getFrozenDisputeAmount($sellerId);

        $availableBalance = max(
            0.0,
            $totalEarnings - $totalSettledPayout - $totalHeldPayout - $frozenDisputeAmount
        );

        return [
            'total_earnings' => $totalEarnings,
            'total_withdrawn' => $totalWithdrawn,
            'total_settled_payout' => $totalSettledPayout,
            'total_held_payout' => $totalHeldPayout,
            'frozen_dispute_amount' => $frozenDisputeAmount,
            'available_balance' => $availableBalance,
        ];
    }

    /**
     * Calculate total frozen funds for active disputes defensively.
     */
    public function getFrozenDisputeAmount(int $sellerId): float
    {
        if (! Schema::hasTable('disputes')) {
            return 0.0;
        }

        return (float) DB::table('disputes')
            ->where('seller_id', $sellerId)
            ->whereIn('status', ['pending', 'under_review'])
            ->sum('amount');
    }

    /**
     * Synchronize the cached users.balance column with the ledger calculation.
     * Call strictly inside write flows (never during GET requests).
     */
    public function syncCachedBalance(int $sellerId): float
    {
        $availableBalance = $this->getBreakdown($sellerId)['available_balance'];

        DB::table('users')
            ->where('id', $sellerId)
            ->update(['balance' => $availableBalance]);

        return $availableBalance;
    }
}

