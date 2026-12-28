<?php

namespace Tests\Feature;

use App\Events\PlatformNotificationEvent;
use App\Events\SellerNotificationEvent;
use App\Jobs\SendPayoutMethodChangedEmailJob;
use App\Mail\PayoutMethodChangedMail;
use App\Models\DigitalProduct;
use App\Models\Dispute;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Models\SupportTicket;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserPayoutDetail;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PayoutPhase3SecurityAndExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $contentAdmin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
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
            'email_verified_at' => now(),
            'balance' => 200000,
        ]);

        PlatformSetting::updateOrCreate(['key' => 'platform_commission_percent'], ['value' => '5']);
        PlatformSetting::updateOrCreate(['key' => 'min_withdraw_amount'], ['value' => '10000']);
        PlatformSetting::updateOrCreate(['key' => 'freeze_payouts'], ['value' => '0']);

        $this->seedSellerEarnings($this->seller, 200000);
    }

    private function seedSellerEarnings(User $seller, float $amount): Transaction
    {
        $product = DigitalProduct::withoutEvents(function () use ($seller, $amount) {
            return DigitalProduct::create([
                'user_id' => $seller->id,
                'title' => 'Produk Fase 3',
                'price' => $amount,
                'description' => 'Produk uji fase 3',
                'platform_type' => 'other',
                'platform_url' => 'https://example.com/produk',
                'button_text' => 'Beli Sekarang',
            ]);
        });

        return Transaction::withoutEvents(function () use ($product, $amount) {
            return Transaction::create([
                'order_id' => 'ORDER-P3-'.uniqid(),
                'product_id' => $product->id,
                'buyer_name' => 'Pembeli',
                'buyer_email' => 'buyer@example.com',
                'qty' => 1,
                'total_price' => $amount,
                'status' => 'success',
            ]);
        });
    }

    public function test_save_payout_method_requires_valid_current_password_and_dispatches_security_email(): void
    {
        // Missing password fails validation.
        $this->actingAs($this->seller)
            ->post(route('admin.payout.method.save'), [
                'method_type' => 'Bank',
                'bank_name' => 'BCA',
                'account_name' => 'Raka Pratama',
                'account_number' => '1234567890',
            ])
            ->assertSessionHasErrors('current_password');

        // Wrong password is rejected and nothing is persisted.
        $this->actingAs($this->seller)
            ->post(route('admin.payout.method.save'), [
                'method_type' => 'Bank',
                'bank_name' => 'BCA',
                'account_name' => 'Raka Pratama',
                'account_number' => '1234567890',
                'current_password' => 'wrong-password',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('user_payout_details', ['user_id' => $this->seller->id]);
        Queue::assertNothingPushed();

        // Correct password saves payout method and dispatches queued security email.
        $this->actingAs($this->seller)
            ->post(route('admin.payout.method.save'), [
                'method_type' => 'Bank',
                'bank_name' => 'BCA',
                'account_name' => 'Raka Pratama',
                'account_number' => '1234567890',
                'current_password' => 'seller-pass-123',
            ])
            ->assertRedirect(route('admin.payout.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('user_payout_details', [
            'user_id' => $this->seller->id,
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
        ]);
        Queue::assertPushed(SendPayoutMethodChangedEmailJob::class);
    }

    public function test_payout_method_changed_mail_masks_account_number(): void
    {
        $this->assertSame('******7890', PayoutMethodChangedMail::maskAccountNumber('1234567890'));
        $this->assertSame('****', PayoutMethodChangedMail::maskAccountNumber('1234'));

        $mail = new PayoutMethodChangedMail($this->seller, 'Bank', 'BCA', '1234567890');
        $html = $mail->build()->render();

        $this->assertStringContainsString('******7890', $html);
        $this->assertStringNotContainsString('1234567890', $html);
    }

    public function test_process_withdrawal_rejects_missing_or_wrong_current_password(): void
    {
        UserPayoutDetail::create([
            'user_id' => $this->seller->id,
            'method_type' => 'Bank',
            'bank_name' => 'BCA',
            'account_name' => 'Raka Pratama',
            'account_number' => '1234567890',
        ]);

        // Missing password fails validation.
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 100000,
            ])
            ->assertSessionHasErrors('current_password');

        // Wrong password is rejected without creating a payout row.
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 100000,
                'current_password' => 'wrong-password',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseCount('payout_transactions', 0);
    }

    public function test_platform_admin_detail_and_table_show_risk_indicators(): void
    {
        $this->seller->forceFill([
            'suspended_at' => now(),
            'email_verified_at' => null,
            'balance' => 150000,
        ])->save();

        $tx = Transaction::whereHas('product', fn ($q) => $q->where('user_id', $this->seller->id))->firstOrFail();

        Dispute::create([
            'dispute_code' => 'DSP-P3-RISK1',
            'transaction_id' => $tx->id,
            'order_id' => $tx->order_id,
            'seller_id' => $this->seller->id,
            'product_id' => $tx->product_id,
            'buyer_name' => 'Buyer',
            'buyer_email' => 'buyer@example.com',
            'amount' => 50000,
            'reason' => 'broken_link',
            'description' => 'Link rusak.',
            'status' => 'pending',
        ]);

        $detail = UserPayoutDetail::create([
            'user_id' => $this->seller->id,
            'method_type' => 'Bank',
            'bank_name' => 'BCA',
            'account_name' => 'Raka Pratama',
            'account_number' => '1234567890',
        ]);
        DB::table('user_payout_details')
            ->where('id', $detail->id)
            ->update(['updated_at' => now()->subHours(5)]);

        $payout = PayoutTransaction::withoutEvents(function () {
            return PayoutTransaction::create([
                'payout_code' => 'PAY-RISK-0001',
                'user_id' => $this->seller->id,
                'amount' => 95000,
                'gross_amount' => 100000,
                'commission' => 5000,
                'commission_percent' => 5,
                'method' => 'Bank',
                'bank_name' => 'BCA',
                'account_name' => 'Raka Pratama',
                'account_number' => '1234567890',
                'status' => 'pending',
                'created_at' => now(),
            ]);
        });

        // Detail JSON returns complete risk indicators.
        $this->actingAs($this->admin)
            ->getJson(route('platform-admin.payouts.show', $payout->id))
            ->assertOk()
            ->assertJsonPath('payout.risk.is_suspended', true)
            ->assertJsonPath('payout.risk.is_email_verified', false)
            ->assertJsonPath('payout.risk.active_disputes_count', 1)
            ->assertJsonPath('payout.risk.active_disputes_amount', 50000)
            ->assertJsonPath('payout.risk.recent_account_change', true)
            ->assertJsonPath('payout.risk.balance_matched', false);

        // Table renders inline risk badges and Export CSV button.
        $this->actingAs($this->admin)
            ->get(route('platform-admin.payouts.index'))
            ->assertOk()
            ->assertSee('Akun Tersuspend')
            ->assertSee('Sengketa Aktif (1)')
            ->assertSee('Rekening <24j')
            ->assertSee('Export CSV');
    }

    public function test_export_csv_applies_filters_has_bom_neutralizes_formulas_and_enforces_rbac(): void
    {
        $injectionSeller = User::factory()->create([
            'role' => 'admin_seller',
            'name' => '=SUM(A1:A2)',
        ]);

        PayoutTransaction::withoutEvents(function () use ($injectionSeller) {
            PayoutTransaction::create([
                'payout_code' => 'PAY-EXP-BANK',
                'user_id' => $injectionSeller->id,
                'amount' => 95000,
                'gross_amount' => 100000,
                'commission' => 5000,
                'commission_percent' => 5,
                'method' => 'Bank',
                'bank_name' => 'BCA',
                'account_name' => '@attacker',
                'account_number' => '1111222233',
                'status' => 'pending',
                'admin_notes' => '+cmd',
            ]);

            PayoutTransaction::create([
                'payout_code' => 'PAY-EXP-DANA',
                'user_id' => $this->seller->id,
                'amount' => 47500,
                'gross_amount' => 50000,
                'commission' => 2500,
                'commission_percent' => 5,
                'method' => 'DANA',
                'account_name' => 'Raka',
                'account_number' => '08123456789',
                'status' => 'completed',
            ]);
        });

        // Non-finance admin cannot export CSV.
        $this->actingAs($this->contentAdmin)
            ->get(route('platform-admin.payouts.export'))
            ->assertForbidden();

        // Filtered CSV export returns UTF-8 BOM, only matching rows, and neutralizes formulas.
        $response = $this->actingAs($this->admin)
            ->get(route('platform-admin.payouts.export', [
                'tab' => 'pending',
                'method' => 'Bank',
            ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('PAY-EXP-BANK', $csv);
        $this->assertStringNotContainsString('PAY-EXP-DANA', $csv);
        $this->assertStringContainsString("'=SUM(A1:A2)", $csv);
        $this->assertStringContainsString("'@attacker", $csv);
        $this->assertStringContainsString("'+cmd", $csv);
    }

    public function test_seller_payout_detail_has_ask_admin_link_and_tickets_prefills_modal(): void
    {
        $payout = PayoutTransaction::withoutEvents(function () {
            return PayoutTransaction::create([
                'payout_code' => 'PAY-TKT-0099',
                'user_id' => $this->seller->id,
                'amount' => 95000,
                'gross_amount' => 100000,
                'commission' => 5000,
                'commission_percent' => 5,
                'method' => 'Bank',
                'bank_name' => 'BCA',
                'account_name' => 'Raka Pratama',
                'account_number' => '1234567890',
                'status' => 'pending',
            ]);
        });

        $expectedTicketUrl = route('admin.tickets.index', [
            'category' => 'payout',
            'payout_code' => 'PAY-TKT-0099',
        ]);

        $this->actingAs($this->seller)
            ->get(route('admin.payout.show', $payout->id))
            ->assertOk()
            ->assertSee('Tanya Admin')
            ->assertSee($expectedTicketUrl);

        // No active ticket: form prefilled and modal auto-opens on DOMContentLoaded.
        $this->actingAs($this->seller)
            ->get($expectedTicketUrl)
            ->assertOk()
            ->assertSee('Pertanyaan Payout PAY-TKT-0099')
            ->assertSee('kode PAY-TKT-0099')
            ->assertSee('value="payout" selected', false)
            ->assertSee("document.addEventListener('DOMContentLoaded', openCreateTicketModal);", false);

        // When an active ticket exists, modal does NOT auto-open.
        SupportTicket::create([
            'ticket_code' => 'TKT-ACT-001',
            'user_id' => $this->seller->id,
            'category' => 'payout',
            'subject' => 'Tiket Aktif',
            'message' => 'Menunggu balasan.',
            'status' => 'open',
            'priority' => 'medium',
        ]);

        $this->actingAs($this->seller)
            ->get($expectedTicketUrl)
            ->assertOk()
            ->assertDontSee("document.addEventListener('DOMContentLoaded', openCreateTicketModal);", false);
    }
}
