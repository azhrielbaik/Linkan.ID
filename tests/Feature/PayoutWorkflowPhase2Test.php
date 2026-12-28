<?php

namespace Tests\Feature;

use App\Events\PlatformNotificationEvent;
use App\Events\SellerNotificationEvent;
use App\Jobs\SendPayoutStatusEmailJob;
use App\Models\DigitalProduct;
use App\Models\PayoutStatusLog;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserPayoutDetail;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PayoutWorkflowPhase2Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $contentAdmin;

    private User $seller;

    private User $otherSeller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        Storage::fake('local');
        Queue::fake();
        Event::fake([PlatformNotificationEvent::class, SellerNotificationEvent::class]);

        $this->admin = User::factory()->create([
            'role' => 'admin_platform',
            'password' => Hash::make('admin-pass-123'),
            'balance' => 0,
        ]);
        $this->contentAdmin = User::factory()->create([
            'role' => 'admin_content',
            'password' => Hash::make('content-pass-123'),
        ]);
        $this->seller = User::factory()->create([
            'role' => 'admin_seller',
            'password' => Hash::make('seller-pass-123'),
            'balance' => 0,
        ]);
        $this->otherSeller = User::factory()->create([
            'role' => 'admin_seller',
            'balance' => 0,
        ]);

        PlatformSetting::updateOrCreate(['key' => 'platform_commission_percent'], ['value' => '5']);
        PlatformSetting::updateOrCreate(['key' => 'min_withdraw_amount'], ['value' => '10000']);
        PlatformSetting::updateOrCreate(['key' => 'freeze_payouts'], ['value' => '0']);

        UserPayoutDetail::create([
            'user_id' => $this->seller->id,
            'method_type' => 'Bank',
            'bank_name' => 'BCA',
            'account_name' => 'Raka Pratama',
            'account_number' => '1234567890',
        ]);

        $this->seedSellerEarnings($this->seller, 200000);
    }

    private function seedSellerEarnings(User $seller, float $amount): void
    {
        $product = DigitalProduct::withoutEvents(function () use ($seller) {
            return DigitalProduct::create([
                'user_id' => $seller->id,
                'title' => 'Produk Workflow',
                'price' => 100000,
                'description' => 'Produk uji workflow',
                'platform_type' => 'other',
                'platform_url' => 'https://example.com/produk',
                'button_text' => 'Beli Sekarang',
            ]);
        });

        Transaction::withoutEvents(function () use ($product, $amount) {
            Transaction::create([
                'order_id' => 'ORDER-WF-'.uniqid(),
                'product_id' => $product->id,
                'buyer_name' => 'Pembeli',
                'buyer_email' => 'buyer@example.com',
                'qty' => 1,
                'total_price' => $amount,
                'status' => 'success',
            ]);
        });
    }

    public function test_full_happy_path_pending_to_processing_to_completed_with_private_proof(): void
    {
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 100000,
                'current_password' => 'seller-pass-123',
            ])
            ->assertRedirect(route('admin.payout.index'))
            ->assertSessionHas('success');

        $payout = PayoutTransaction::where('user_id', $this->seller->id)->firstOrFail();
        $this->assertSame('pending', $payout->status);
        $this->assertNotEmpty($payout->payout_code);
        $this->assertSame(5.0, (float) $payout->commission_percent);
        $this->assertSame('BCA', $payout->bank_name);
        $this->assertDatabaseHas('payout_status_logs', ['payout_id' => $payout->id, 'to_status' => 'pending']);
        Queue::assertPushed(SendPayoutStatusEmailJob::class);

        // Change global commission percent after submission — snapshot must stay locked at 5%.
        PlatformSetting::updateOrCreate(['key' => 'platform_commission_percent'], ['value' => '10']);

        // Cannot jump directly from pending to completed.
        $this->actingAs($this->admin)
            ->post(route('platform-admin.payouts.complete', $payout->id), [
                'admin_password' => 'admin-pass-123',
                'reference_number' => 'TRF-DIRECT',
                'transfer_proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('pending', $payout->fresh()->status);

        // Step 1: Admin starts processing.
        $this->actingAs($this->admin)
            ->post(route('platform-admin.payouts.process', $payout->id))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('processing', $payout->fresh()->status);

        // Step 2: Seller cannot cancel once processing.
        $this->actingAs($this->seller)
            ->post(route('admin.payout.cancel', $payout->id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('processing', $payout->fresh()->status);

        // Step 3: Admin completes with reference number & private proof file.
        $this->actingAs($this->admin)
            ->post(route('platform-admin.payouts.complete', $payout->id), [
                'admin_password' => 'admin-pass-123',
                'reference_number' => 'TRF-20261228-001',
                'transfer_proof' => UploadedFile::fake()->create('bukti.pdf', 120, 'application/pdf'),
                'admin_notes' => 'Dana sudah masuk BCA.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $payout->refresh();
        $this->assertSame('completed', $payout->status);
        $this->assertSame('TRF-20261228-001', $payout->reference_number);
        $this->assertNotEmpty($payout->transfer_proof);
        $this->assertNotNull($payout->completed_at);
        Storage::disk('local')->assertExists($payout->transfer_proof);

        // Commission recorded once using locked 5% snapshot, NOT added to admin user balance.
        $this->assertSame(1, DB::table('platform_commissions')->where('payout_id', $payout->id)->count());
        $this->assertDatabaseHas('platform_commissions', [
            'payout_id' => $payout->id,
            'amount' => 100000,
            'commission' => 5000,
        ]);
        $this->assertSame(0.0, (float) DB::table('users')->where('id', $this->admin->id)->value('balance'));

        // Timeline contains all 3 transitions.
        $this->assertSame(
            ['pending', 'processing', 'completed'],
            PayoutStatusLog::where('payout_id', $payout->id)->orderBy('id')->pluck('to_status')->all()
        );

        // Private proof authorization checks.
        $this->actingAs($this->seller)->get(route('admin.payout.proof', $payout->id))->assertOk();
        $this->actingAs($this->admin)->get(route('platform-admin.payouts.proof', $payout->id))->assertOk();
        $this->actingAs($this->otherSeller)->get(route('admin.payout.proof', $payout->id))->assertForbidden();
        $this->actingAs($this->otherSeller)->get(route('admin.payout.show', $payout->id))->assertForbidden();

        // Detail views render cleanly on both dashboards.
        $this->actingAs($this->seller)
            ->get(route('admin.payout.show', $payout->id))
            ->assertOk()
            ->assertSee($payout->payout_code)
            ->assertSee('TRF-20261228-001')
            ->assertSee('Unduh Bukti Transfer');

        $this->actingAs($this->admin)
            ->getJson(route('platform-admin.payouts.show', $payout->id))
            ->assertOk()
            ->assertJsonPath('payout.payout_code', $payout->payout_code)
            ->assertJsonPath('payout.status', 'completed')
            ->assertJsonCount(3, 'payout.timeline');
    }

    public function test_seller_can_cancel_pending_payout_and_balance_returns(): void
    {
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 80000,
                'current_password' => 'seller-pass-123',
            ])
            ->assertRedirect();

        $payout = PayoutTransaction::where('user_id', $this->seller->id)->firstOrFail();
        $this->assertSame(120000.0, (float) DB::table('users')->where('id', $this->seller->id)->value('balance'));

        $this->actingAs($this->seller)
            ->post(route('admin.payout.cancel', $payout->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $payout->fresh()->status);
        $this->assertNotNull($payout->fresh()->cancelled_at);
        $this->assertSame(200000.0, (float) DB::table('users')->where('id', $this->seller->id)->value('balance'));
    }

    public function test_hold_and_freeze_blocks_complete_but_allows_reject(): void
    {
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 100000,
                'current_password' => 'seller-pass-123',
            ])
            ->assertRedirect();

        $payout = PayoutTransaction::where('user_id', $this->seller->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('platform-admin.payouts.hold', $payout->id), [
                'admin_notes' => 'Sedang dilakukan pengecekan sengketa.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('on_hold', $payout->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('platform-admin.payouts.process', $payout->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        // Enable freeze_payouts: complete must be blocked, reject must still work.
        PlatformSetting::updateOrCreate(['key' => 'freeze_payouts'], ['value' => '1']);

        $this->actingAs($this->admin)
            ->post(route('platform-admin.payouts.complete', $payout->id), [
                'admin_password' => 'admin-pass-123',
                'reference_number' => 'TRF-BLOCKED',
                'transfer_proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('processing', $payout->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('platform-admin.payouts.reject', $payout->id), [
                'rejection_reason' => 'Rekening tidak dapat menerima transfer.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('rejected', $payout->fresh()->status);
        $this->assertSame(200000.0, (float) DB::table('users')->where('id', $this->seller->id)->value('balance'));
    }

    public function test_non_finance_rbac_role_is_forbidden_from_payout_admin_endpoints(): void
    {
        $payout = PayoutTransaction::withoutEvents(function () {
            return PayoutTransaction::create([
                'payout_code' => 'PAY-RBAC-0001',
                'user_id' => $this->seller->id,
                'amount' => 95000,
                'gross_amount' => 100000,
                'commission' => 5000,
                'commission_percent' => 5,
                'method' => 'Bank',
                'bank_name' => 'BCA',
                'account_name' => 'Raka',
                'account_number' => '1234567890',
                'status' => 'pending',
            ]);
        });

        $this->actingAs($this->contentAdmin)->get(route('platform-admin.payouts.index'))->assertForbidden();
        $this->actingAs($this->contentAdmin)->get(route('platform-admin.payouts.show', $payout->id))->assertForbidden();
        $this->actingAs($this->contentAdmin)->post(route('platform-admin.payouts.process', $payout->id))->assertForbidden();
        $this->actingAs($this->contentAdmin)->post(route('platform-admin.payouts.hold', $payout->id), ['admin_notes' => 'Hold'])->assertForbidden();
        $this->actingAs($this->contentAdmin)->post(route('platform-admin.payouts.reject', $payout->id), ['rejection_reason' => 'No'])->assertForbidden();
    }
}
