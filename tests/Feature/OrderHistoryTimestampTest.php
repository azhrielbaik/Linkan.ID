<?php

namespace Tests\Feature;

use App\Models\DigitalProduct;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderHistoryTimestampTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private DigitalProduct $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create([
            'role' => 'admin_seller',
        ]);

        $this->product = DigitalProduct::withoutEvents(function () {
            return DigitalProduct::create([
                'user_id' => $this->seller->id,
                'title' => 'Tahu Semuedang',
                'price' => 70000,
                'description' => 'Test product description',
                'platform_type' => 'other',
                'platform_url' => 'https://example.com/download',
                'button_text' => 'Beli Sekarang',
            ]);
        });
    }

    private function createTransactionAtUtc(string $utcTimestamp, string $orderId, string $buyerName = 'Buyer Test'): Transaction
    {
        return Transaction::withoutEvents(function () use ($utcTimestamp, $orderId, $buyerName) {
            $utc = Carbon::parse($utcTimestamp, 'UTC');

            $transaction = Transaction::create([
                'product_id' => $this->product->id,
                'buyer_name' => $buyerName,
                'buyer_email' => 'buyer@example.com',
                'qty' => 1,
                'total_price' => 70000,
                'status' => 'success',
                'order_id' => $orderId,
            ]);

            $transaction->forceFill([
                'created_at' => $utc,
                'updated_at' => $utc,
            ])->saveQuietly();

            return $transaction;
        });
    }

    public function test_order_detail_displays_created_at_in_wib_without_mutating_model(): void
    {
        $transaction = $this->createTransactionAtUtc('2026-12-03 01:06:57', 'ORDER-WIB-DETAIL');

        $response = $this->actingAs($this->seller)
            ->get(route('admin.orders.detail', ['id' => $transaction->id]));

        $response->assertOk();
        $response->assertSee('08:06 WIB');
        $response->assertDontSee('01:06');

        $fresh = $transaction->fresh();
        $this->assertEquals('UTC', $fresh->created_at->timezoneName);
        $this->assertEquals('03 Des 2026, 08:06 WIB', $fresh->formatted_created_at);
        $this->assertEquals('UTC', $fresh->created_at->timezoneName);
    }

    public function test_order_history_index_displays_wib_date_and_tooltip_across_utc_midnight(): void
    {
        // 2026-12-02 18:30:00 UTC is 2026-12-03 01:30:00 WIB
        $this->createTransactionAtUtc('2026-12-02 18:30:00', 'ORDER-MIDNIGHT-WIB');

        $response = $this->actingAs($this->seller)->get(route('admin.orders'));

        $response->assertOk();
        $response->assertSee('03 Des 2026, 01:30 WIB');
        $response->assertSee('03 Des 2026');
    }

    public function test_order_history_date_filter_matches_wib_calendar_day(): void
    {
        // Should match 2026-12-03 WIB (01:30 WIB)
        $this->createTransactionAtUtc('2026-12-02 18:30:00', 'ORDER-IN-WIB-DAY', 'Buyer Early WIB');
        // Should NOT match 2026-12-03 WIB (it is 2026-12-02 23:30 WIB)
        $this->createTransactionAtUtc('2026-12-02 16:30:00', 'ORDER-PREV-WIB-DAY', 'Buyer Prev WIB');

        $response = $this->actingAs($this->seller)->get(route('admin.orders', [
            'date' => '2026-12-03',
        ]));

        $response->assertOk();

        $orderIds = $response->viewData('transactions')->pluck('order_id')->all();
        $this->assertContains('ORDER-IN-WIB-DAY', $orderIds);
        $this->assertNotContains('ORDER-PREV-WIB-DAY', $orderIds);

        preg_match('/<tbody id="ordersListContainer">(.*?)<\/tbody>/s', $response->getContent(), $tbodyMatches);
        $this->assertNotEmpty($tbodyMatches);
        $this->assertStringContainsString('Buyer Early WIB', $tbodyMatches[1]);
        $this->assertStringNotContainsString('Buyer Prev WIB', $tbodyMatches[1]);
    }

    public function test_transaction_formatted_created_at_returns_fallback_when_null(): void
    {
        $transaction = new Transaction;

        $this->assertEquals('-', $transaction->formatted_created_at);
        $this->assertEquals('-', $transaction->formatted_created_date);
    }
}
