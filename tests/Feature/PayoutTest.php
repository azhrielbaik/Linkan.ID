<?php

namespace Tests\Feature;

use App\Models\DigitalProduct;
use App\Models\Dispute;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test unauthenticated user is redirected to login.
     */
    public function test_unauthenticated_user_cannot_access_payout(): void
    {
        $response = $this->get(route('admin.payout.index'));

        $response->assertRedirect();
    }

    /**
     * Test authenticated seller can access payout overview without 500 error.
     */
    public function test_authenticated_user_can_access_payout_index(): void
    {
        $user = User::factory()->create([
            'role' => 'admin_seller',
            'balance' => 500000,
        ]);

        $response = $this->actingAs($user)->get(route('admin.payout.index'));

        $response->assertStatus(200);
        $response->assertViewIs('admin_seller.features.payouts.index');
        $response->assertViewHas(['totalEarnings', 'totalWithdrawn', 'currentBalance', 'frozenDisputeAmount']);
    }

    public function test_active_dispute_funds_are_shown_and_withheld_once_from_withdrawable_balance(): void
    {
        $seller = User::factory()->create([
            'role' => 'admin_seller',
            'balance' => 0,
        ]);

        $product = DigitalProduct::withoutEvents(function () use ($seller) {
            return DigitalProduct::create([
                'user_id' => $seller->id,
                'title' => 'Disputed Product',
                'price' => 100000,
                'description' => 'Test product',
                'platform_type' => 'other',
                'platform_url' => 'https://example.com/download',
                'button_text' => 'Buy now',
            ]);
        });

        $sqlite = DB::getDriverName() === 'sqlite';
        if ($sqlite) {
            DB::statement('PRAGMA ignore_check_constraints = ON');
        }

        try {
            $transactions = Transaction::withoutEvents(function () use ($product) {
                return collect([
                    ['order_id' => 'ORDER-PAID', 'status' => 'success', 'total_price' => 100000],
                    ['order_id' => 'ORDER-DISPUTED', 'status' => 'disputed', 'total_price' => 30000],
                ])->map(function (array $data) use ($product) {
                    return Transaction::create(array_merge($data, [
                        'product_id' => $product->id,
                        'buyer_name' => 'Buyer',
                        'buyer_email' => 'buyer@example.com',
                        'qty' => 1,
                    ]));
                });
            });
        } finally {
            if ($sqlite) {
                DB::statement('PRAGMA ignore_check_constraints = OFF');
            }
        }

        Dispute::create([
            'dispute_code' => 'DSP-20261203-TEST1',
            'transaction_id' => $transactions[1]->id,
            'order_id' => $transactions[1]->order_id,
            'seller_id' => $seller->id,
            'product_id' => $product->id,
            'buyer_name' => 'Buyer',
            'buyer_email' => 'buyer@example.com',
            'amount' => 30000,
            'reason' => 'broken_link',
            'description' => 'The download link is not working.',
            'status' => 'pending',
        ]);

        $payoutService = app(\App\Services\AdminSeller\PayoutService::class);
        $overview = $payoutService->getPayoutOverview($seller);

        $this->assertSame(130000.0, $overview['totalEarnings']);
        $this->assertSame(30000.0, $overview['frozenDisputeAmount']);
        $this->assertSame(100000.0, $overview['currentBalance']);

        $payoutService->processWithdrawal($seller, [
            'amount_raw' => 80000,
            'method' => 'DANA',
            'account_name' => 'Seller',
            'account_detail' => '08123456789',
        ]);

        $this->assertDatabaseHas('payout_transactions', [
            'user_id' => $seller->id,
            'gross_amount' => 80000,
            'status' => 'pending',
        ]);
    }

    /**
     * Test authenticated seller can access withdraw form.
     */
    public function test_authenticated_user_can_access_withdraw_form(): void
    {
        $user = User::factory()->create([
            'role' => 'admin_seller',
            'balance' => 500000,
        ]);

        $response = $this->actingAs($user)->get(route('admin.payout.withdraw'));

        $response->assertStatus(200);
        $response->assertViewIs('admin_seller.features.payouts.withdraw');
    }

    /**
     * Test authenticated seller can access payout method form.
     */
    public function test_authenticated_user_can_access_payout_method_form(): void
    {
        $user = User::factory()->create([
            'role' => 'admin_seller',
        ]);

        $response = $this->actingAs($user)->get(route('admin.payout.method'));

        $response->assertStatus(200);
        $response->assertViewIs('admin_seller.features.payouts.method');
    }

    /**
     * Test authenticated seller can access payout history.
     */
    public function test_authenticated_user_can_access_payout_history(): void
    {
        $user = User::factory()->create([
            'role' => 'admin_seller',
        ]);

        $response = $this->actingAs($user)->get(route('admin.payout.history'));

        $response->assertStatus(200);
        $response->assertViewIs('admin_seller.features.payouts.history');
    }
}
