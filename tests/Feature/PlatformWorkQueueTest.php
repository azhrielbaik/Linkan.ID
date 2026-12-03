<?php

namespace Tests\Feature;

use App\Models\DigitalProduct;
use App\Models\Dispute;
use App\Models\PayoutTransaction;
use App\Models\SupportTicket;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformWorkQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_links_show_the_same_outstanding_work_as_the_counts(): void
    {
        $admin = User::factory()->create(['role' => 'admin_platform']);
        $seller = User::factory()->create();
        $this->actingAs($admin);
        $this->freezeTime();

        foreach (['pending', 'approved'] as $status) {
            $product = DigitalProduct::create([
                'user_id' => $seller->id, 'title' => $status, 'price' => 10000,
                'platform_type' => 'upload', 'button_text' => 'Beli', 'verification_status' => $status,
            ]);
            PayoutTransaction::create([
                'user_id' => $seller->id, 'amount' => 10000, 'method' => 'bank', 'status' => $status,
            ]);
        }

        foreach (['pending', 'under_review', 'resolved_rejected', 'resolved_refunded'] as $status) {
            $order = Transaction::create([
                'order_id' => $status, 'product_id' => $product->id, 'buyer_name' => 'Buyer',
                'buyer_email' => 'buyer@example.test', 'qty' => 1, 'total_price' => 10000, 'status' => 'success',
            ]);
            Dispute::create([
                'dispute_code' => $status, 'order_id' => $order->order_id, 'transaction_id' => $order->id,
                'product_id' => $product->id, 'seller_id' => $seller->id, 'buyer_name' => 'Buyer',
                'buyer_email' => 'buyer@example.test', 'amount' => 10000, 'reason' => 'other', 'description' => 'Test',
                'status' => $status,
            ]);
        }

        foreach ([
            ['new', 'open', []], ['seller-last', 'in_progress', [true, false]],
            ['admin-last', 'open', [false, true]], ['closed', 'closed', [false]], ['resolved', 'resolved', []],
        ] as [$code, $status, $replies]) {
            $ticket = SupportTicket::create([
                'ticket_code' => $code, 'user_id' => $seller->id, 'subject' => $code,
                'message' => 'Test', 'status' => $status,
            ]);
            foreach ($replies as $fromAdmin) {
                $ticket->replies()->create([
                    'user_id' => $fromAdmin ? $admin->id : $seller->id,
                    'is_admin_reply' => $fromAdmin, 'message' => 'Reply',
                ]);
            }
        }

        $dashboard = $this->get(route('platform-admin.dashboard'))->assertOk()
            ->assertViewHas('workQueue', ['products' => 1, 'payouts' => 1, 'tickets' => 2, 'disputes' => 2]);
        foreach ([
            ['verifikasi', ['status' => 'pending'], 'products', 'verification_status', ['pending']],
            ['payouts.index', ['tab' => 'pending'], 'payouts', 'status', ['pending']],
            ['tickets.index', ['status' => 'awaiting_admin_reply'], 'tickets', 'ticket_code', ['new', 'seller-last']],
            ['disputes.index', ['status' => 'awaiting_decision'], 'disputes', 'status', ['pending', 'under_review']],
        ] as [$route, $filter, $list, $column, $expected]) {
            $url = route('platform-admin.'.$route, $filter);
            $dashboard->assertSee('href="'.$url.'"', false);
            $rows = $this->get($url)->assertOk()->viewData($list);
            $this->assertEqualsCanonicalizing($expected, $rows->pluck($column)->all());
        }
    }
}
