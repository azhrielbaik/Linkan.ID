<?php

namespace App\Services\AdminSeller;

use App\Models\DigitalProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * Get seller dashboard statistics.
     */
    public function getDashboardStats(User $user): array
    {
        app(OrderService::class)->autoCancelExpiredPendingOrders($user->id, 24);

        $totalProducts = DigitalProduct::where('user_id', $user->id)->count();

        $totalViews = DB::table('link_views')
            ->where('user_id', $user->id)
            ->count();

        // Consolidated single query for transactions join digital_products
        $transactionStats = DB::table('transactions')
            ->join('digital_products', 'transactions.product_id', '=', 'digital_products.id')
            ->where('digital_products.user_id', $user->id)
            ->where('transactions.status', 'success')
            ->selectRaw('COUNT(*) as total_clicks, COALESCE(SUM(transactions.qty), 0) as lifetime_orders, COALESCE(SUM(transactions.total_price), 0) as total_sales')
            ->first();

        $totalClicks = (int) ($transactionStats->total_clicks ?? 0);
        $lifetimeOrders = (int) ($transactionStats->lifetime_orders ?? 0);
        $totalSales = (float) ($transactionStats->total_sales ?? 0);

        // Consolidated single query for payout transactions
        $payoutStats = DB::table('payout_transactions')
            ->where('user_id', $user->id)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status IN ('approved', 'completed') THEN COALESCE(gross_amount, amount) ELSE 0 END), 0) as approved_gross,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN COALESCE(gross_amount, amount) ELSE 0 END), 0) as pending_gross
            ")
            ->first();

        $approvedGross = (float) ($payoutStats->approved_gross ?? 0);
        $pendingGross = (float) ($payoutStats->pending_gross ?? 0);

        // Saldo yang tersedia: pendapatan kotor penjualan dikurangi payout yang approved dan pending
        // Transaksi payout yang berstatus 'rejected' tidak dihitung sebagai pengurang sehingga otomatis kembali ke user
        $availableBalance = max(0, $totalSales - $approvedGross - $pendingGross);

        // Self-healing: sinkronkan nilai users.balance jika terjadi inkonsistensi
        $currentBalance = (float) (DB::table('users')->where('id', $user->id)->value('balance') ?? 0);
        if ($currentBalance != $availableBalance) {
            DB::table('users')
                ->where('id', $user->id)
                ->update(['balance' => $availableBalance]);
            $currentBalance = $availableBalance;
        }

        $totalEarnings = $availableBalance;

        $appearance = \App\Models\Appearance::where('user_id', $user->id)->first();
        $totalShortlinks = \App\Models\Shortlink::where('user_id', $user->id)->count();
        $activeMicrosite = ($appearance && $appearance->is_active) ? 1 : 1;

        $announcements = \App\Models\BroadcastAnnouncement::currentlyActive()->latest()->get();

        // Appeal Data
        $appealData = $this->getAppealData($user);

        // Platform Admin Notices (pengumuman, penahanan dana/sengketa, payout ditolak/ditahan, moderasi produk, suspensi, banding)
        $platformNotices = $this->buildPlatformNotices($user, $announcements, $appealData['appeals'] ?? collect());

        // Recent Transactions for "Your Lesson" table equivalent
        $recentTransactions = DB::table('transactions')
            ->join('digital_products', 'transactions.product_id', '=', 'digital_products.id')
            ->where('digital_products.user_id', $user->id)
            ->select('transactions.*', 'digital_products.title as product_title')
            ->orderBy('transactions.created_at', 'desc')
            ->limit(4)
            ->get();

        // Recent Activities for Sidebar (using existing notification method)
        $activitiesResponse = $this->fetchSellerNotificationsData($user);
        $recentActivities = collect($activitiesResponse['notifications'])->take(4);

        return array_merge([
            'totalProducts' => $totalProducts,
            'totalViews' => $totalViews,
            'totalClicks' => $totalClicks,
            'totalShortlinks' => $totalShortlinks,
            'activeMicrosite' => $activeMicrosite,
            'lifetimeOrders' => $lifetimeOrders,
            'totalEarnings' => $totalEarnings,
            'appearance' => $appearance,
            'announcements' => $announcements,
            'platformNotices' => $platformNotices,
            'recentTransactions' => $recentTransactions,
            'recentActivities' => $recentActivities,
        ], collect($appealData)->except('appeals')->all());
    }

    /**
     * Calculate and return appeal data for the user.
     */
    private function getAppealData(User $user): array
    {
        $appeals = \App\Models\SuspensionAppeal::where('user_id', $user->id)->orderBy('created_at', 'asc')->get();
        $activeAppeal = $appeals->last();
        $totalAppealsCount = $appeals->count();
        $maxAppeals = 3;
        $remainingAttempts = max(0, $maxAppeals - $totalAppealsCount);
        $canSubmitAppeal = true;
        $cooldownUntil = null;
        $remainingCooldownText = null;

        if ($totalAppealsCount >= $maxAppeals) {
            $canSubmitAppeal = false;
        } elseif ($activeAppeal && $activeAppeal->status === 'rejected') {
            $rejectedAt = \Carbon\Carbon::parse($activeAppeal->resolved_at ?? $activeAppeal->updated_at);
            $cooldownUntil = $rejectedAt->copy()->addDay();
            if (now()->lt($cooldownUntil)) {
                $canSubmitAppeal = false;
                $diff = now()->diff($cooldownUntil);
                $remainingParts = [];
                if ($diff->h > 0) {
                    $remainingParts[] = $diff->h.' jam';
                }
                if ($diff->i > 0) {
                    $remainingParts[] = $diff->i.' menit';
                }
                if (empty($remainingParts)) {
                    $remainingParts[] = $diff->s.' detik';
                }
                $remainingCooldownText = implode(' ', $remainingParts);
            }
        }

        return [
            'appeals' => $appeals,
            'activeAppeal' => $activeAppeal,
            'totalAppealsCount' => $totalAppealsCount,
            'maxAppeals' => $maxAppeals,
            'remainingAttempts' => $remainingAttempts,
            'canSubmitAppeal' => $canSubmitAppeal,
            'cooldownUntil' => $cooldownUntil,
            'remainingCooldownText' => $remainingCooldownText,
        ];
    }

    /**
     * Aggregate clickable notices originating from Platform Admin for the seller dashboard.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildPlatformNotices(User $user, $announcements, $appeals): array
    {
        $notices = array_merge(
            array_filter([$this->buildSuspensionNotice($user)]),
            $this->buildDisputeNotices($user),
            $this->buildPayoutNotices($user),
            $this->buildModerationNotices($user),
            $this->buildAppealNotices($appeals),
            $this->buildAnnouncementNotices($announcements),
        );

        usort($notices, function (array $a, array $b) {
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }

            return $b['timestamp'] <=> $a['timestamp'];
        });

        return array_slice($notices, 0, 6);
    }

    private function buildSuspensionNotice(User $user): ?array
    {
        if (! $user->isSuspended()) {
            return null;
        }

        $untilText = $user->suspended_until
            ? 'hingga '.$user->suspended_until->format('d M Y, H:i')
            : 'hingga pemberitahuan lebih lanjut';
        $reason = $user->suspend_reason ?: 'Pelanggaran ketentuan platform.';

        return [
            'id' => 'suspension_active',
            'category' => 'Penangguhan Akun',
            'severity' => 'danger',
            'priority' => 1,
            'icon' => 'fas fa-ban',
            'title' => 'Akun Anda Sedang Ditangguhkan',
            'summary' => "Penangguhan berlaku {$untilText}. Alasan: {$reason}",
            'full_message' => "Akun Anda saat ini ditangguhkan oleh Admin Platform {$untilText}.\n\nAlasan: {$reason}\n\nAnda dapat mengajukan banding melalui banner penangguhan di bagian atas dashboard.",
            'meta' => $user->suspended_until ? 'Berakhir: '.$user->suspended_until->format('d M Y, H:i') : 'Status: Penangguhan Aktif',
            'time_ago' => 'Saat ini',
            'timestamp' => now()->timestamp,
            'action_label' => 'Ajukan Banding',
            'action_url' => '#suspension-banner',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildDisputeNotices(User $user): array
    {
        $disputes = \App\Models\Dispute::where('seller_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $notices = [];
        foreach ($disputes as $dispute) {
            $isActiveHold = in_array($dispute->status, ['pending', 'under_review'], true);
            $amountFormatted = 'Rp '.number_format((float) $dispute->amount, 0, ',', '.');
            $createdAt = \Carbon\Carbon::parse($dispute->created_at);

            $notesBlock = $dispute->admin_notes ? "\n\nCatatan Admin: {$dispute->admin_notes}" : '';
            $title = $isActiveHold
                ? "Penahanan Dana / Sengketa ({$dispute->dispute_code})"
                : "Keputusan Sengketa ({$dispute->dispute_code})";

            $summary = $isActiveHold
                ? "Dana {$amountFormatted} terkait pesanan {$dispute->order_id} sedang ditinjau ({$dispute->reason_label})."
                : "Status: {$dispute->status_label} untuk pesanan {$dispute->order_id} ({$amountFormatted}).";

            $notices[] = [
                'id' => 'dispute_'.$dispute->id,
                'category' => $isActiveHold ? 'Penahanan Dana' : 'Sengketa',
                'severity' => $isActiveHold ? 'danger' : ($dispute->status === 'resolved_refunded' ? 'warning' : 'success'),
                'priority' => $isActiveHold ? 1 : 3,
                'icon' => $isActiveHold ? 'fas fa-hand-holding-dollar' : 'fas fa-scale-balanced',
                'title' => $title,
                'summary' => $summary,
                'full_message' => "{$summary}\n\nAlasan: {$dispute->reason_label}\nStatus: {$dispute->status_label}\nPesanan: {$dispute->order_id}\nNominal: {$amountFormatted}{$notesBlock}",
                'meta' => "Order: {$dispute->order_id} • {$amountFormatted}",
                'time_ago' => $createdAt->diffForHumans(),
                'timestamp' => $createdAt->timestamp,
                'action_label' => 'Lihat Pesanan',
                'action_url' => route('admin.orders'),
            ];
        }

        return $notices;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildPayoutNotices(User $user): array
    {
        $payouts = \App\Models\PayoutTransaction::where('user_id', $user->id)
            ->whereIn('status', ['rejected', 'failed', 'hold', 'on_hold'])
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $notices = [];
        foreach ($payouts as $payout) {
            $isHold = in_array($payout->status, ['hold', 'on_hold'], true);
            $amountFormatted = 'Rp '.number_format((float) $payout->amount, 0, ',', '.');
            $updatedAt = \Carbon\Carbon::parse($payout->updated_at);
            $reason = $payout->rejection_reason ?: 'Tidak ada catatan tambahan dari Admin Platform.';

            $notices[] = [
                'id' => 'payout_notice_'.$payout->id,
                'category' => $isHold ? 'Penahanan Dana' : 'Penarikan Dana',
                'severity' => 'danger',
                'priority' => $isHold ? 1 : 2,
                'icon' => 'fas fa-wallet',
                'title' => $isHold ? "Penarikan Dana Ditahan ({$amountFormatted})" : "Penarikan Dana Ditolak ({$amountFormatted})",
                'summary' => "Alasan: {$reason}",
                'full_message' => ($isHold ? 'Permintaan penarikan dana Anda sedang ditahan oleh Admin Platform.' : 'Permintaan penarikan dana Anda ditolak oleh Admin Platform dan saldo telah dikembalikan.')."\n\nNominal: {$amountFormatted}\nAlasan: {$reason}",
                'meta' => "Payout #{$payout->id} • {$amountFormatted}",
                'time_ago' => $updatedAt->diffForHumans(),
                'timestamp' => $updatedAt->timestamp,
                'action_label' => 'Riwayat Payout',
                'action_url' => route('admin.payout.history'),
            ];
        }

        return $notices;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildModerationNotices(User $user): array
    {
        $products = DigitalProduct::where('user_id', $user->id)
            ->where(function ($query) {
                $query->where('verification_status', 'rejected')
                    ->orWhereNotNull('takedown_at');
            })
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $notices = [];
        foreach ($products as $product) {
            $isTakedown = $product->takedown_at !== null;
            $reason = ($isTakedown ? $product->takedown_reason : $product->rejection_reason)
                ?: 'Silakan periksa kembali kelengkapan dan kepatuhan produk Anda.';
            $updatedAt = \Carbon\Carbon::parse($product->takedown_at ?? $product->updated_at);

            $notices[] = [
                'id' => 'moderation_'.$product->id,
                'category' => 'Moderasi Produk',
                'severity' => 'warning',
                'priority' => 2,
                'icon' => 'fas fa-shield-exclamation',
                'title' => $isTakedown ? "Produk Ditakedown: {$product->title}" : "Produk Ditolak: {$product->title}",
                'summary' => "Alasan: {$reason}",
                'full_message' => ($isTakedown ? 'Produk Anda dinonaktifkan sementara oleh Admin Platform.' : 'Pengajuan produk Anda ditolak oleh Admin Platform.')."\n\nProduk: {$product->title}\nAlasan: {$reason}",
                'meta' => "Produk #{$product->id}",
                'time_ago' => $updatedAt->diffForHumans(),
                'timestamp' => $updatedAt->timestamp,
                'action_label' => 'Periksa Produk',
                'action_url' => route('admin.digital-products.edit', $product->id),
            ];
        }

        return $notices;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildAppealNotices($appeals): array
    {
        $notices = [];
        foreach ($appeals->whereIn('status', ['approved', 'rejected'])->sortByDesc('updated_at')->take(3) as $appeal) {
            $isApproved = $appeal->status === 'approved';
            $resolvedAt = \Carbon\Carbon::parse($appeal->resolved_at ?? $appeal->updated_at);
            $notes = $appeal->admin_notes ? "\n\nCatatan Admin: {$appeal->admin_notes}" : '';

            $notices[] = [
                'id' => 'appeal_notice_'.$appeal->id,
                'category' => 'Keputusan Banding',
                'severity' => $isApproved ? 'success' : 'danger',
                'priority' => 2,
                'icon' => 'fas fa-gavel',
                'title' => $isApproved ? 'Banding Akun Disetujui' : 'Banding Akun Ditolak',
                'summary' => $isApproved
                    ? 'Akun Anda telah dipulihkan oleh Admin Platform.'
                    : 'Permohonan banding akun Anda ditolak oleh Admin Platform.',
                'full_message' => ($isApproved
                    ? 'Permohonan banding Anda telah disetujui dan akun Anda kembali aktif.'
                    : 'Permohonan banding Anda belum dapat disetujui oleh Admin Platform.').$notes,
                'meta' => 'Status: '.($isApproved ? 'Disetujui' : 'Ditolak'),
                'time_ago' => $resolvedAt->diffForHumans(),
                'timestamp' => $resolvedAt->timestamp,
                'action_label' => null,
                'action_url' => null,
            ];
        }

        return $notices;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildAnnouncementNotices($announcements): array
    {
        $notices = [];
        foreach ($announcements->take(5) as $ann) {
            $severity = in_array($ann->type, ['danger', 'warning', 'success', 'info'], true)
                ? $ann->type
                : 'info';
            $icon = match ($severity) {
                'danger' => 'fas fa-bullhorn',
                'warning' => 'fas fa-triangle-exclamation',
                'success' => 'fas fa-circle-check',
                default => 'fas fa-circle-info',
            };
            $createdAt = \Carbon\Carbon::parse($ann->created_at);

            $notices[] = [
                'id' => 'announcement_'.$ann->id,
                'category' => 'Pengumuman',
                'severity' => $severity,
                'priority' => $severity === 'danger' ? 2 : 4,
                'icon' => $icon,
                'title' => $ann->title,
                'summary' => $ann->message,
                'full_message' => $ann->message,
                'meta' => 'Dari: Admin Platform',
                'time_ago' => $createdAt->diffForHumans(),
                'timestamp' => $createdAt->timestamp,
                'action_label' => null,
                'action_url' => null,
            ];
        }

        return $notices;
    }

    /**
     * Fetch seller notification data.
     */
    public function fetchSellerNotificationsData(User $user): array
    {
        $notifications = [];

        // 1. Transactions (Success & Failed/Pending/Cancel)
        $transactions = DB::table('transactions')
            ->join('digital_products', 'transactions.product_id', '=', 'digital_products.id')
            ->where('digital_products.user_id', $user->id)
            ->select('transactions.*', 'digital_products.title as product_title')
            ->orderBy('transactions.updated_at', 'desc')
            ->limit(10)
            ->get();

        foreach ($transactions as $t) {
            $timeAgo = \Carbon\Carbon::parse($t->updated_at)->diffForHumans();
            $buyerName = $t->buyer_name ?? 'Seseorang';
            $isSuccess = $t->status === 'success';

            $notifications[] = [
                'id' => 'tx_'.$t->id,
                'type' => 'transaction',
                'status' => $t->status,
                'title' => $isSuccess ? 'Pembayaran Diterima!' : 'Pembaruan Pesanan',
                'message' => $isSuccess
                    ? "{$buyerName} membeli {$t->product_title}"
                    : "Pesanan {$t->product_title} dari {$buyerName} berstatus: {$t->status}",
                'buyer_name' => $buyerName,
                'product_title' => $t->product_title,
                'amount' => (float) ($t->total_price ?? 0),
                'avatar_url' => 'https://ui-avatars.com/api/?name='.urlencode($buyerName).'&background=random',
                'url' => route('admin.orders'),
                'time_ago' => $timeAgo,
                'timestamp' => strtotime($t->updated_at),
            ];
        }

        // 2. Withdrawal / Payout Updates
        $payouts = DB::table('payout_transactions')
            ->where('user_id', $user->id)
            ->orderBy('updated_at', 'desc')
            ->limit(5)
            ->get();

        foreach ($payouts as $p) {
            $timeAgo = \Carbon\Carbon::parse($p->updated_at)->diffForHumans();
            $isCompleted = in_array($p->status, ['completed', 'success', 'approved']);

            $notifications[] = [
                'id' => 'pay_'.$p->id,
                'type' => 'payout',
                'status' => $isCompleted ? 'success' : 'rejected',
                'title' => $isCompleted ? 'Penarikan Dana Berhasil' : 'Penarikan Dana Gagal',
                'message' => $isCompleted
                    ? 'Penarikan Rp '.number_format($p->amount, 0, ',', '.')." ke {$p->method} berhasil"
                    : 'Penarikan Rp '.number_format($p->amount, 0, ',', '.').' ditolak',
                'amount' => (float) $p->amount,
                'method' => $p->method,
                'avatar_url' => null,
                'url' => route('admin.payout.history'),
                'time_ago' => $timeAgo,
                'timestamp' => strtotime($p->updated_at),
            ];
        }

        // 3. User Suspension Alert (Current Status)
        if ($user->isSuspended()) {
            $notifications[] = [
                'id' => 'sys_suspension',
                'type' => 'system_alert',
                'status' => 'suspended',
                'title' => 'AKUN DITANGGUHKAN',
                'message' => 'Sistem membekukan akun Anda. Segera ajukan banding.',
                'avatar_url' => null,
                'url' => route('admin.dashboard'),
                'time_ago' => 'Saat Ini',
                'timestamp' => time(),
            ];
        }

        // 4. Appeal Status Updates (Approved/Rejected)
        $appealUpdates = \App\Models\SuspensionAppeal::where('user_id', $user->id)
            ->whereIn('status', ['approved', 'rejected'])
            ->orderBy('updated_at', 'desc')
            ->limit(3)
            ->get();

        foreach ($appealUpdates as $appeal) {
            $timeAgo = \Carbon\Carbon::parse($appeal->resolved_at ?? $appeal->updated_at)->diffForHumans();
            $isApproved = $appeal->status === 'approved';

            $notifications[] = [
                'id' => 'appeal_'.$appeal->id,
                'type' => 'appeal',
                'status' => $appeal->status,
                'title' => $isApproved ? 'Banding Akun Disetujui!' : 'Banding Akun Ditolak',
                'message' => $isApproved
                    ? 'Banding Akun disetujui, akun dipulihkan'
                    : 'Banding Akun ditolak oleh Admin Platform',
                'avatar_url' => null,
                'url' => route('admin.dashboard'),
                'time_ago' => $timeAgo,
                'timestamp' => strtotime($appeal->resolved_at ?? $appeal->updated_at),
            ];
        }

        // 5. Broadcast Announcements Aktif
        $broadcasts = DB::table('broadcast_announcements')
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        foreach ($broadcasts as $b) {
            $timeAgo = \Carbon\Carbon::parse($b->created_at)->diffForHumans();
            $notifications[] = [
                'id' => 'broadcast_'.$b->id,
                'type' => 'broadcast',
                'status' => 'active',
                'title' => $b->title,
                'message' => 'Pengumuman: '.$b->title,
                'avatar_url' => null,
                'url' => route('admin.dashboard'),
                'time_ago' => $timeAgo,
                'timestamp' => strtotime($b->created_at),
            ];
        }

        // 6. Out-of-Stock Product Alerts (termasuk info asal microsite)
        $notifications = array_merge($notifications, $this->buildOutOfStockNotifications($user));

        // Urutkan berdasarkan timestamp terbaru
        usort($notifications, function ($a, $b) {
            return $b['timestamp'] - $a['timestamp'];
        });

        $readKeys = DB::table('notification_reads')
            ->where('user_id', $user->id)
            ->whereIn('notification_key', array_column($notifications, 'id'))
            ->pluck('notification_key')
            ->all();
        $readKeys = array_flip($readKeys);
        foreach ($notifications as &$notification) {
            $notification['is_read'] = isset($readKeys[$notification['id']]);
        }
        unset($notification);
        $unreadCount = count(array_filter($notifications, fn ($notification) => ! $notification['is_read']));

        return [
            'status' => 'success',
            'unread_count' => $unreadCount,
            'notifications' => array_slice($notifications, 0, 20),
            'all_keys' => array_column($notifications, 'id'),
        ];
    }

    public function markNotificationRead(User $user, string $notificationKey): void
    {
        DB::table('notification_reads')->updateOrInsert(
            ['user_id' => $user->id, 'notification_key' => $notificationKey],
            ['updated_at' => now(), 'created_at' => now()]
        );
    }

    public function markAllNotificationsRead(User $user): void
    {
        $data = $this->fetchSellerNotificationsData($user);
        $keys = $data['all_keys'] ?? array_column($data['notifications'] ?? [], 'id');
        foreach ($keys as $key) {
            $this->markNotificationRead($user, (string) $key);
        }
    }

    /**
     * Build out-of-stock alerts including which microsite(s) host each product.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildOutOfStockNotifications(User $user): array
    {
        $outOfStockProducts = DigitalProduct::where('user_id', $user->id)
            ->where('has_quantity_limit', true)
            ->where(function ($query) {
                $query->whereNull('quantity')
                    ->orWhere('quantity', '<=', 0);
            })
            ->where('is_active', true)
            ->orderBy('updated_at', 'desc')
            ->limit(10)
            ->get();

        if ($outOfStockProducts->isEmpty()) {
            return [];
        }

        $appearances = \App\Models\Appearance::where('user_id', $user->id)
            ->get(['id', 'title', 'name', 'alias', 'blocks_order']);

        $notifications = [];

        foreach ($outOfStockProducts as $product) {
            $matchedMicrosites = [];
            $firstAppearanceId = null;

            foreach ($appearances as $appearance) {
                if (in_array((int) $product->id, $appearance->getDigitalProductIds(), true)) {
                    $label = trim(strip_tags((string) ($appearance->title ?: $appearance->name ?: $appearance->alias)));
                    $matchedMicrosites[] = $appearance->alias
                        ? "{$label} (linkan.id/{$appearance->alias})"
                        : $label;
                    $firstAppearanceId ??= $appearance->id;
                }
            }

            $micrositeText = ! empty($matchedMicrosites)
                ? 'Microsite: '.implode(', ', $matchedMicrosites)
                : 'Belum terpasang di microsite';

            $targetUrl = $firstAppearanceId
                ? route('admin.microsites.index', ['mode' => 'edit', 'id' => $firstAppearanceId, 'adjust_stock' => $product->id])
                : route('admin.digital-products.index', ['adjust_stock' => $product->id]);

            $notifications[] = [
                'id' => 'oos_'.$product->id,
                'type' => 'out_of_stock',
                'status' => 'out_of_stock',
                'title' => 'Stok Produk Habis!',
                'message' => "Stok habis: {$product->title} — {$micrositeText}. Segera tambah stok agar dapat dibeli kembali.",
                'product_id' => $product->id,
                'product_title' => $product->title,
                'microsites' => $matchedMicrosites,
                'avatar_url' => null,
                'url' => $targetUrl,
                'time_ago' => \Carbon\Carbon::parse($product->updated_at)->diffForHumans(),
                'timestamp' => strtotime((string) $product->updated_at),
            ];
        }

        return $notifications;
    }
}
