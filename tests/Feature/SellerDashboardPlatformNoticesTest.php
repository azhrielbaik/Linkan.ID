<?php

namespace Tests\Feature;

use App\Models\BroadcastAnnouncement;
use App\Models\DigitalProduct;
use App\Models\Dispute;
use App\Models\PayoutTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerDashboardPlatformNoticesTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_replaces_recent_products_with_empty_platform_notices_state(): void
    {
        $seller = User::factory()->create(['role' => 'admin_seller']);

        $this->actingAs($seller)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pemberitahuan Admin Platform')
            ->assertSee('Semua dalam kondisi aman')
            ->assertDontSee('recent-products-section', false);
    }

    public function test_dashboard_displays_dispute_hold_payout_and_broadcast_notices(): void
    {
        $admin = User::factory()->create(['role' => 'platform_admin']);
        $seller = User::factory()->create(['role' => 'admin_seller']);

        $product = DigitalProduct::create([
            'user_id' => $seller->id,
            'title' => 'Produk Moderasi',
            'pricing_type' => 'fixed',
            'price' => 100000,
            'verification_status' => 'rejected',
            'rejection_reason' => 'Konten kurang lengkap',
            'platform_type' => 'other',
            'deliverable_type' => 'other',
            'deliverable_url' => 'https://example.com',
            'button_text' => 'Beli',
        ]);

        $transaction = Transaction::create([
            'order_id' => 'ORD-HOLD-123',
            'product_id' => $product->id,
            'buyer_name' => 'Pembeli',
            'buyer_email' => 'buyer@example.com',
            'qty' => 1,
            'total_price' => 100000,
            'status' => 'success',
        ]);

        Dispute::create([
            'dispute_code' => 'DSP-001',
            'transaction_id' => $transaction->id,
            'order_id' => $transaction->order_id,
            'seller_id' => $seller->id,
            'product_id' => $product->id,
            'buyer_name' => 'Pembeli',
            'buyer_email' => 'buyer@example.com',
            'amount' => 100000,
            'reason' => 'corrupted_file',
            'description' => 'File tidak bisa dibuka',
            'status' => 'under_review',
            'admin_notes' => 'Dana ditahan sementara hingga verifikasi selesai.',
        ]);

        PayoutTransaction::create([
            'user_id' => $seller->id,
            'amount' => 50000,
            'gross_amount' => 55000,
            'method' => 'bank_transfer',
            'account_name' => 'Seller Test',
            'account_number' => '1234567890',
            'bank_name' => 'BCA',
            'status' => 'rejected',
            'rejection_reason' => 'Nomor rekening tidak sesuai',
        ]);

        BroadcastAnnouncement::create([
            'admin_id' => $admin->id,
            'title' => 'Pemeliharaan Sistem Minggu Ini',
            'message' => 'Akan ada pemeliharaan rutin pukul 02.00 WIB.',
            'type' => 'info',
            'target_role' => 'all',
            'is_active' => true,
        ]);

        $response = $this->actingAs($seller)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('Pemberitahuan Admin Platform')
            ->assertSee('Penahanan Dana')
            ->assertSee('DSP-001')
            ->assertSee('Penarikan Dana Ditolak')
            ->assertSee('Produk Ditolak: Produk Moderasi')
            ->assertSee('Pemeliharaan Sistem Minggu Ini')
            ->assertSee('id="platformNoticeModal"', false)
            ->assertDontSee('recent-products-section', false);
    }
}

