<?php

namespace Tests\Feature;

use App\Events\PlatformNotificationEvent;
use App\Events\SellerNotificationEvent;
use App\Jobs\SendPayoutMethodChangedEmailJob;
use App\Jobs\SendPayoutStatusEmailJob;
use App\Models\DigitalProduct;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserPayoutDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SellerWithdrawFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Event::fake([PlatformNotificationEvent::class, SellerNotificationEvent::class]);

        $this->seller = User::factory()->create([
            'role' => 'admin_seller',
            'password' => Hash::make('seller-pass-123'),
            'balance' => 150000,
        ]);

        PlatformSetting::updateOrCreate(['key' => 'platform_commission_percent'], ['value' => '5']);
        PlatformSetting::updateOrCreate(['key' => 'min_withdraw_amount'], ['value' => '10000']);
        PlatformSetting::updateOrCreate(['key' => 'freeze_payouts'], ['value' => '0']);

        $product = DigitalProduct::withoutEvents(function () {
            return DigitalProduct::create([
                'user_id' => $this->seller->id,
                'title' => 'Produk Tarik Dana',
                'price' => 150000,
                'description' => 'Produk uji withdraw',
                'platform_type' => 'other',
                'platform_url' => 'https://example.com/produk',
                'button_text' => 'Beli Sekarang',
            ]);
        });

        Transaction::withoutEvents(function () use ($product) {
            Transaction::create([
                'order_id' => 'ORDER-WD-'.uniqid(),
                'product_id' => $product->id,
                'buyer_name' => 'Pembeli',
                'buyer_email' => 'buyer@example.com',
                'qty' => 1,
                'total_price' => 150000,
                'status' => 'success',
            ]);
        });
    }

    public function test_withdraw_page_shows_method_dropdown_and_bank_options_when_no_saved_method(): void
    {
        $this->actingAs($this->seller)
            ->get(route('admin.payout.withdraw'))
            ->assertOk()
            ->assertSee('data-payout-method-select', false)
            ->assertSee('value="Bank"', false)
            ->assertSee('value="DANA"', false)
            ->assertSee('value="ShopeePay"', false)
            ->assertSee('BCA')
            ->assertSee('Bank Lainnya')
            ->assertDontSee('value="-"', false);
    }

    public function test_withdraw_without_saved_method_requires_destination_fields(): void
    {
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 50000,
                'current_password' => 'seller-pass-123',
            ])
            ->assertSessionHasErrors(['method', 'account_name', 'account_detail']);

        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 50000,
                'current_password' => 'seller-pass-123',
                'method' => 'Bank',
                'account_name' => 'Raka Pratama',
                'account_detail' => '1234567890',
            ])
            ->assertSessionHasErrors(['bank_name']);
    }

    public function test_withdraw_without_saved_method_saves_destination_and_creates_payout(): void
    {
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 100000,
                'current_password' => 'seller-pass-123',
                'method' => 'Bank',
                'bank_name' => 'Mandiri',
                'account_name' => 'Raka Pratama',
                'account_detail' => '1400012345678',
            ])
            ->assertRedirect(route('admin.payout.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('user_payout_details', [
            'user_id' => $this->seller->id,
            'method_type' => 'Bank',
            'bank_name' => 'Mandiri',
            'account_name' => 'Raka Pratama',
            'account_number' => '1400012345678',
        ]);

        $this->assertDatabaseHas('payout_transactions', [
            'user_id' => $this->seller->id,
            'gross_amount' => 100000,
            'commission' => 5000,
            'amount' => 95000,
            'method' => 'Bank',
            'bank_name' => 'Mandiri',
            'account_name' => 'Raka Pratama',
            'account_number' => '1400012345678',
            'status' => 'pending',
        ]);

        Queue::assertPushed(SendPayoutMethodChangedEmailJob::class);
        Queue::assertPushed(SendPayoutStatusEmailJob::class);
    }

    public function test_withdraw_with_wrong_password_does_not_save_new_method_or_payout(): void
    {
        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 100000,
                'current_password' => 'wrong-pass',
                'method' => 'DANA',
                'account_name' => 'Raka Pratama',
                'account_detail' => '081234567890',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('user_payout_details', ['user_id' => $this->seller->id]);
        $this->assertDatabaseCount('payout_transactions', 0);
        Queue::assertNothingPushed();
    }

    public function test_withdraw_with_saved_method_shows_summary_and_ignores_spoofed_destination(): void
    {
        UserPayoutDetail::create([
            'user_id' => $this->seller->id,
            'method_type' => 'Bank',
            'bank_name' => 'BCA',
            'account_name' => 'Seller Asli',
            'account_number' => '9876543210',
        ]);

        $this->actingAs($this->seller)
            ->get(route('admin.payout.withdraw'))
            ->assertOk()
            ->assertSee('Bank — BCA')
            ->assertSee('9876543210')
            ->assertSee('Seller Asli')
            ->assertSee(route('admin.payout.method'));

        $this->actingAs($this->seller)
            ->post(route('admin.payout.withdraw.process'), [
                'amount_raw' => 80000,
                'current_password' => 'seller-pass-123',
                'method' => 'DANA',
                'account_name' => 'Attacker',
                'account_detail' => '089999999999',
            ])
            ->assertRedirect(route('admin.payout.index'))
            ->assertSessionHas('success');

        $payout = PayoutTransaction::where('user_id', $this->seller->id)->firstOrFail();
        $this->assertSame('Bank', $payout->method);
        $this->assertSame('BCA', $payout->bank_name);
        $this->assertSame('Seller Asli', $payout->account_name);
        $this->assertSame('9876543210', $payout->account_number);
    }

    public function test_method_form_and_payout_index_render_bank_options_and_detail_links(): void
    {
        $payout = PayoutTransaction::withoutEvents(function () {
            return PayoutTransaction::create([
                'payout_code' => 'PAY-IDX-0001',
                'user_id' => $this->seller->id,
                'amount' => 47500,
                'gross_amount' => 50000,
                'commission' => 2500,
                'commission_percent' => 5,
                'method' => 'Bank',
                'bank_name' => 'BRI',
                'account_name' => 'Raka',
                'account_number' => '1122334455',
                'status' => 'processing',
            ]);
        });

        $this->actingAs($this->seller)
            ->get(route('admin.payout.method'))
            ->assertOk()
            ->assertSee('value="Bank"', false)
            ->assertSee('value="DANA"', false)
            ->assertSee('value="ShopeePay"', false)
            ->assertSee('BRI')
            ->assertSee('Bank Lainnya');

        $this->actingAs($this->seller)
            ->get(route('admin.payout.index'))
            ->assertOk()
            ->assertSee('PAY-IDX-0001')
            ->assertSee('Processing')
            ->assertSee(route('admin.payout.show', $payout->id));
    }
}

