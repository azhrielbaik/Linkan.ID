<?php

namespace Tests\Feature;

use App\Events\PlatformNotificationEvent;
use App\Events\SellerNotificationEvent;
use App\Models\DigitalProduct;
use App\Models\Dispute;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserPayoutDetail;
use App\Services\AdminSeller\DashboardService;
use App\Services\AdminSeller\PayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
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

        UserPayoutDetail::create([
            'user_id' => $seller->id,
            'method_type' => 'DANA',
            'account_name' => 'Seller Asli',
            'account_number' => '08123456789',
        ]);

        $payoutService = app(PayoutService::class);
        $overview = $payoutService->getPayoutOverview($seller);

        $this->assertSame(130000.0, $overview['totalEarnings']);
        $this->assertSame(30000.0, $overview['frozenDisputeAmount']);
        $this->assertSame(100000.0, $overview['currentBalance']);

        // Read-only GET helper must not rewrite users.balance.
        $this->assertSame(0.0, (float) DB::table('users')->where('id', $seller->id)->value('balance'));

        // Dashboard and Payout overview must report the exact same available balance.
        $dashboardStats = app(DashboardService::class)->getDashboardStats($seller);
        $this->assertSame(100000.0, $dashboardStats['totalEarnings']);
        $this->assertSame(0.0, (float) DB::table('users')->where('id', $seller->id)->value('balance'));

        Event::fake([PlatformNotificationEvent::class, SellerNotificationEvent::class]);

        // Attempt to spoof payout destination in input body — server must snapshot user_payout_details.
        $payoutService->processWithdrawal($seller, [
            'amount_raw' => 80000,
            'method' => 'Bank',
            'bank_name' => 'FAKEBANK',
            'account_name' => 'Attacker',
            'account_detail' => '9999999999',
        ]);

        $this->assertDatabaseHas('payout_transactions', [
            'user_id' => $seller->id,
            'gross_amount' => 80000,
            'method' => 'DANA',
            'account_name' => 'Seller Asli',
            'account_number' => '08123456789',
            'bank_name' => null,
            'status' => 'pending',
        ]);

        $this->assertSame(20000.0, (float) DB::table('users')->where('id', $seller->id)->value('balance'));

        Event::assertDispatched(PlatformNotificationEvent::class);
        Event::assertDispatched(SellerNotificationEvent::class, fn (SellerNotificationEvent $event) => $event->sellerId === $seller->id);
    }

    public function test_pending_payout_notification_is_not_labeled_as_rejected(): void
    {
        $seller = User::factory()->create(['role' => 'admin_seller']);

        PayoutTransaction::withoutEvents(function () use ($seller) {
            return PayoutTransaction::create([
                'user_id' => $seller->id,
                'amount' => 95000,
                'gross_amount' => 100000,
                'commission' => 5000,
                'method' => 'DANA',
                'account_name' => 'Seller',
                'account_number' => '08123456789',
                'status' => 'pending',
            ]);
        });

        $data = app(DashboardService::class)->fetchSellerNotificationsData($seller);
        $payoutNotif = collect($data['notifications'])->firstWhere('type', 'payout');

        $this->assertNotNull($payoutNotif);
        $this->assertSame('pending', $payoutNotif['status']);
        $this->assertSame('Pengajuan Menunggu Verifikasi', $payoutNotif['title']);
        $this->assertStringNotContainsString('ditolak', strtolower($payoutNotif['message']));
    }

    public function test_platform_admin_approve_does_not_credit_admin_balance_and_uses_localized_base_url(): void
    {
        Event::fake([PlatformNotificationEvent::class, SellerNotificationEvent::class]);

        $this->seed(\Database\Seeders\RbacSeeder::class);

        $admin = User::factory()->create([
            'role' => 'admin_platform',
            'password' => Hash::make('secret-password'),
            'balance' => 0,
        ]);
        $seller = User::factory()->create([
            'role' => 'admin_seller',
            'balance' => 0,
        ]);

        PlatformSetting::updateOrCreate(['key' => 'platform_commission_percent'], ['value' => '5']);

        $payout = PayoutTransaction::withoutEvents(function () use ($seller) {
            return PayoutTransaction::create([
                'user_id' => $seller->id,
                'amount' => 95000,
                'gross_amount' => 100000,
                'commission' => 5000,
                'method' => 'DANA',
                'account_name' => 'Seller',
                'account_number' => '08123456789',
                'status' => 'pending',
            ]);
        });

        $this->actingAs($admin)
            ->get(route('platform-admin.payouts.index'))
            ->assertOk()
            ->assertSee("payoutsBaseUrl: '".route('platform-admin.payouts.index')."'", false);

        $this->actingAs($admin)
            ->post(route('platform-admin.payouts.approve', ['id' => $payout->id]), [
                'admin_password' => 'secret-password',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $payout->fresh()->status);
        $this->assertSame(0.0, (float) DB::table('users')->where('id', $admin->id)->value('balance'));
        $this->assertDatabaseHas('platform_commissions', [
            'seller_id' => $seller->id,
            'platform_admin_id' => $admin->id,
            'amount' => 100000,
            'commission' => 5000,
        ]);

        Event::assertDispatched(SellerNotificationEvent::class, fn (SellerNotificationEvent $event) => $event->sellerId === $seller->id);
    }

    public function test_platform_admin_reject_syncs_seller_cached_balance(): void
    {
        Event::fake([PlatformNotificationEvent::class, SellerNotificationEvent::class]);

        $this->seed(\Database\Seeders\RbacSeeder::class);

        $admin = User::factory()->create(['role' => 'admin_platform']);
        $seller = User::factory()->create(['role' => 'admin_seller', 'balance' => 0]);

        $product = DigitalProduct::withoutEvents(function () use ($seller) {
            return DigitalProduct::create([
                'user_id' => $seller->id,
                'title' => 'Product A',
                'price' => 100000,
                'description' => 'Test',
                'platform_type' => 'other',
                'platform_url' => 'https://example.com',
                'button_text' => 'Buy',
            ]);
        });

        Transaction::withoutEvents(function () use ($product) {
            return Transaction::create([
                'order_id' => 'ORDER-REJ-1',
                'product_id' => $product->id,
                'buyer_name' => 'Buyer',
                'buyer_email' => 'buyer@example.com',
                'qty' => 1,
                'total_price' => 100000,
                'status' => 'success',
            ]);
        });

        $payout = PayoutTransaction::withoutEvents(function () use ($seller) {
            return PayoutTransaction::create([
                'user_id' => $seller->id,
                'amount' => 95000,
                'gross_amount' => 100000,
                'commission' => 5000,
                'method' => 'DANA',
                'account_name' => 'Seller',
                'account_number' => '08123456789',
                'status' => 'pending',
            ]);
        });

        $this->actingAs($admin)
            ->post(route('platform-admin.payouts.reject', ['id' => $payout->id]), [
                'rejection_reason' => 'Nomor DANA tidak aktif.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('rejected', $payout->fresh()->status);
        $this->assertSame(100000.0, (float) DB::table('users')->where('id', $seller->id)->value('balance'));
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
     * Test deprecated payout history page has been removed completely.
     */
    public function test_payout_history_page_is_removed(): void
    {
        $user = User::factory()->create([
            'role' => 'admin_seller',
        ]);

        $response = $this->actingAs($user)->get('/id/admin/payout/history');

        $response->assertNotFound();
    }
}
