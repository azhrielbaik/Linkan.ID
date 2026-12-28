<?php

namespace App\Services;

use App\Jobs\SendPayoutStatusEmailJob;
use App\Mail\SendDigitalProductMail;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\UserPayoutDetail;
use App\Services\AdminSeller\SellerBalanceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Encapsulates all payout state transitions, DB locking, commission recording,
 * private proof storage, status timeline logging, and transactional email dispatch.
 */
class PayoutWorkflowService
{
    /**
     * Explicit whitelist of valid payout status transitions.
     *
     * @var array<string, array<int, string>>
     */
    public const TRANSITIONS = [
        'pending' => ['cancelled', 'processing', 'on_hold', 'rejected', 'approved'],
        'on_hold' => ['processing', 'rejected'],
        'processing' => ['completed', 'on_hold', 'rejected'],
        'completed' => [],
        'approved' => [],
        'rejected' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly SellerBalanceService $balanceService
    ) {}

    public function canTransition(string $fromStatus, string $toStatus): bool
    {
        return in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true);
    }

    public function cancelBySeller(int $payoutId, User $seller, ?string $note = null): PayoutTransaction
    {
        return DB::transaction(function () use ($payoutId, $seller, $note) {
            $payout = PayoutTransaction::where('id', $payoutId)
                ->where('user_id', $seller->id)
                ->lockForUpdate()
                ->first();

            if (! $payout) {
                throw new \DomainException('Permintaan payout tidak ditemukan.');
            }

            if (! $this->canTransition($payout->status, 'cancelled')) {
                throw new \DomainException('Pengajuan hanya dapat dibatalkan saat masih menunggu verifikasi admin.');
            }

            $fromStatus = $payout->status;
            $payout->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            $this->balanceService->syncCachedBalance((int) $seller->id);
            $payout->recordStatusLog($fromStatus, 'cancelled', $seller, $note ?: 'Dibatalkan oleh seller sebelum diproses.');

            ActivityLogger::log(
                'cancel_payout',
                "Seller {$seller->name} membatalkan pengajuan payout {$this->displayCode($payout)}.",
                ['payout_id' => $payout->id, 'payout_code' => $payout->payout_code, 'gross_amount' => (float) ($payout->gross_amount ?? $payout->amount)],
                $seller->id
            );

            PlatformAdminService::clearNotificationsCache();

            return $payout->fresh(['statusLogs.actor', 'user', 'processor']);
        });
    }

    public function startProcessing(int $payoutId, User $admin): PayoutTransaction
    {
        return DB::transaction(function () use ($payoutId, $admin) {
            $payout = PayoutTransaction::where('id', $payoutId)->lockForUpdate()->first();
            $this->assertAdminTransition($payout, 'processing');

            $fromStatus = $payout->status;
            $payout->update([
                'status' => 'processing',
                'processed_by' => $admin->id,
                'processing_at' => now(),
            ]);

            $payout->recordStatusLog($fromStatus, 'processing', $admin, 'Pengajuan diklaim dan sedang diproses tim keuangan.');

            ActivityLogger::log(
                'process_payout',
                "Memulai proses payout {$this->displayCode($payout)} sebesar Rp ".number_format((float) $payout->amount, 0, ',', '.').'.',
                ['payout_id' => $payout->id, 'payout_code' => $payout->payout_code, 'seller_id' => $payout->user_id]
            );

            PlatformAdminService::clearNotificationsCache();

            return $payout->fresh(['statusLogs.actor', 'user', 'processor']);
        });
    }

    public function holdByAdmin(int $payoutId, User $admin, string $adminNotes): PayoutTransaction
    {
        $payout = DB::transaction(function () use ($payoutId, $admin, $adminNotes) {
            $payout = PayoutTransaction::where('id', $payoutId)->lockForUpdate()->first();
            $this->assertAdminTransition($payout, 'on_hold');

            $fromStatus = $payout->status;
            $payout->update([
                'status' => 'on_hold',
                'admin_notes' => $adminNotes,
                'processed_by' => $admin->id,
            ]);

            $payout->recordStatusLog($fromStatus, 'on_hold', $admin, $adminNotes);

            ActivityLogger::log(
                'hold_payout',
                "Menahan sementara payout {$this->displayCode($payout)}. Catatan: {$adminNotes}",
                ['payout_id' => $payout->id, 'payout_code' => $payout->payout_code, 'seller_id' => $payout->user_id]
            );

            PlatformAdminService::clearNotificationsCache();

            return $payout;
        });

        $this->dispatchStatusEmail((int) $payout->id, 'on_hold');

        return $payout->fresh(['statusLogs.actor', 'user', 'processor']);
    }

    public function completeByAdmin(
        int $payoutId,
        User $admin,
        string $referenceNumber,
        UploadedFile $proofFile,
        ?string $adminNotes = null
    ): PayoutTransaction {
        if ((bool) PlatformSetting::get('freeze_payouts', 0)) {
            throw new \DomainException('Pencairan dana tidak dapat diselesaikan karena mode "Freeze Payouts" sedang aktif di Pengaturan Platform.');
        }

        $storedProofPath = $this->storePrivateProof($proofFile);

        try {
            $payout = DB::transaction(function () use ($payoutId, $admin, $referenceNumber, $storedProofPath, $adminNotes) {
                $payout = PayoutTransaction::where('id', $payoutId)->lockForUpdate()->first();
                $this->assertAdminTransition($payout, 'completed');

                $fromStatus = $payout->status;
                [$grossAmount, $commission] = $this->resolveCommissionAmounts($payout);

                $payout->update([
                    'status' => 'completed',
                    'reference_number' => $referenceNumber,
                    'transfer_proof' => $storedProofPath,
                    'admin_notes' => $adminNotes ?: $payout->admin_notes,
                    'processed_at' => now(),
                    'completed_at' => now(),
                    'processed_by' => $admin->id,
                ]);

                $this->recordCommissionOnce($payout, (int) $admin->id, $grossAmount, $commission);
                $payout->recordStatusLog($fromStatus, 'completed', $admin, "Transfer selesai. No. Referensi: {$referenceNumber}".($adminNotes ? " — {$adminNotes}" : ''));

                ActivityLogger::log(
                    'complete_payout',
                    "Menyelesaikan transfer payout {$this->displayCode($payout)} sebesar Rp ".number_format((float) $payout->amount, 0, ',', '.')." (Ref: {$referenceNumber}).",
                    [
                        'payout_id' => $payout->id,
                        'payout_code' => $payout->payout_code,
                        'seller_id' => $payout->user_id,
                        'net_amount' => (float) $payout->amount,
                        'gross_amount' => $grossAmount,
                        'commission' => $commission,
                        'reference_number' => $referenceNumber,
                    ]
                );

                PlatformAdminService::clearNotificationsCache();

                return $payout;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedProofPath);
            throw $e;
        }

        $this->dispatchStatusEmail((int) $payout->id, 'completed');

        return $payout->fresh(['statusLogs.actor', 'user', 'processor']);
    }

    public function approveLegacyByAdmin(int $payoutId, User $admin): PayoutTransaction
    {
        if ((bool) PlatformSetting::get('freeze_payouts', 0)) {
            throw new \DomainException('Pencairan dana tidak dapat disetujui karena mode "Freeze Payouts" sedang aktif di Pengaturan Platform. Nonaktifkan status pembekuan terlebih dahulu jika ingin memproses dana.');
        }

        $payout = DB::transaction(function () use ($payoutId, $admin) {
            $payout = PayoutTransaction::where('id', $payoutId)->lockForUpdate()->first();
            $this->assertAdminTransition($payout, 'approved');

            $fromStatus = $payout->status;
            [$grossAmount, $commission] = $this->resolveCommissionAmounts($payout);

            $payout->update([
                'status' => 'approved',
                'processed_at' => now(),
                'completed_at' => now(),
                'processed_by' => $admin->id,
            ]);

            $this->recordCommissionOnce($payout, (int) $admin->id, $grossAmount, $commission);
            $payout->recordStatusLog($fromStatus, 'approved', $admin, 'Disetujui oleh admin platform.');

            ActivityLogger::log(
                'approve_payout',
                'Menyetujui penarikan dana Rp '.number_format((float) $payout->amount, 0, ',', '.')." ke {$payout->account_name} ({$payout->method})",
                [
                    'payout_id' => $payout->id,
                    'seller_id' => $payout->user_id,
                    'net_amount' => (float) $payout->amount,
                    'gross_amount' => $grossAmount,
                    'commission' => $commission,
                    'method' => $payout->method,
                    'account_name' => $payout->account_name,
                ]
            );

            PlatformAdminService::clearNotificationsCache();

            return $payout;
        });

        $this->dispatchStatusEmail((int) $payout->id, 'approved');

        return $payout->fresh(['statusLogs.actor', 'user', 'processor']);
    }

    public function rejectByAdmin(int $payoutId, User $admin, string $reason): PayoutTransaction
    {
        $payout = DB::transaction(function () use ($payoutId, $admin, $reason) {
            $payout = PayoutTransaction::where('id', $payoutId)->lockForUpdate()->first();
            $this->assertAdminTransition($payout, 'rejected');

            $fromStatus = $payout->status;
            $refundAmount = (float) ($payout->gross_amount ?? $payout->amount);

            $payout->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'processed_at' => now(),
                'processed_by' => $admin->id,
            ]);

            $this->balanceService->syncCachedBalance((int) $payout->user_id);
            $payout->recordStatusLog($fromStatus, 'rejected', $admin, $reason);

            ActivityLogger::log(
                'reject_payout',
                "Menolak penarikan dana {$this->displayCode($payout)} sebesar Rp ".number_format((float) $payout->amount, 0, ',', '.').". Alasan: {$reason}",
                [
                    'payout_id' => $payout->id,
                    'payout_code' => $payout->payout_code,
                    'seller_id' => $payout->user_id,
                    'refund_amount' => $refundAmount,
                    'method' => $payout->method,
                    'rejection_reason' => $reason,
                ]
            );

            PlatformAdminService::clearNotificationsCache();

            return $payout;
        });

        $this->dispatchStatusEmail((int) $payout->id, 'rejected');

        return $payout->fresh(['statusLogs.actor', 'user', 'processor']);
    }

    public function downloadProof(PayoutTransaction $payout): StreamedResponse
    {
        $path = (string) ($payout->transfer_proof ?? '');
        if ($path === '' || str_contains($path, '..') || ! Storage::disk('local')->exists($path)) {
            abort(404, 'Bukti transfer tidak ditemukan.');
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION) ?: 'bin';
        $filename = 'bukti-payout-'.($payout->payout_code ?: $payout->id).'.'.$extension;

        return Storage::disk('local')->download($path, $filename);
    }

    public function formatDetailPayload(PayoutTransaction $payout, ?string $proofUrl = null): array
    {
        $payout->loadMissing(['user', 'processor', 'statusLogs.actor']);

        return [
            'id' => $payout->id,
            'payout_code' => $this->displayCode($payout),
            'status' => $payout->status,
            'status_label' => $payout->status_label,
            'seller_name' => $payout->user->name ?? '-',
            'seller_email' => $payout->user->email ?? '-',
            'method' => $payout->method,
            'bank_name' => $payout->bank_name,
            'account_name' => $payout->account_name,
            'account_number' => $payout->account_number,
            'gross_amount' => (float) ($payout->gross_amount ?? $payout->amount),
            'commission' => (float) ($payout->commission ?? 0),
            'commission_percent' => $payout->commission_percent !== null ? (float) $payout->commission_percent : null,
            'net_amount' => (float) $payout->amount,
            'reference_number' => $payout->reference_number,
            'rejection_reason' => $payout->rejection_reason,
            'admin_notes' => $payout->admin_notes,
            'has_transfer_proof' => ! empty($payout->transfer_proof),
            'transfer_proof_url' => ! empty($payout->transfer_proof) ? $proofUrl : null,
            'created_at' => $payout->created_at?->format('d M Y, H:i'),
            'processing_at' => $payout->processing_at?->format('d M Y, H:i'),
            'completed_at' => $payout->completed_at?->format('d M Y, H:i'),
            'cancelled_at' => $payout->cancelled_at?->format('d M Y, H:i'),
            'risk' => $this->buildRiskIndicators($payout),
            'timeline' => $payout->statusLogs->map(fn ($log) => [
                'from_status' => $log->from_status,
                'to_status' => $log->to_status,
                'actor_name' => $log->actor->name ?? 'Sistem',
                'actor_role' => $log->actor_role,
                'note' => $log->note,
                'created_at' => $log->created_at?->format('d M Y, H:i'),
            ])->values()->all(),
        ];
    }

    /**
     * Build risk & ledger reconciliation indicators for Platform Admin review.
     *
     * @return array<string, mixed>
     */
    public function buildRiskIndicators(PayoutTransaction $payout): array
    {
        $seller = $payout->user;
        $sellerId = (int) $payout->user_id;

        $activeDisputesCount = 0;
        $activeDisputesAmount = 0.0;
        if (Schema::hasTable('disputes')) {
            $disputeAgg = DB::table('disputes')
                ->where('seller_id', $sellerId)
                ->whereIn('status', ['pending', 'under_review'])
                ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(amount), 0) as total_amount')
                ->first();
            $activeDisputesCount = (int) ($disputeAgg->total_count ?? 0);
            $activeDisputesAmount = (float) ($disputeAgg->total_amount ?? 0);
        }

        $recentAccountChange = false;
        $accountUpdatedAt = null;
        if (Schema::hasTable('user_payout_details')) {
            $detail = UserPayoutDetail::where('user_id', $sellerId)->first(['updated_at']);
            if ($detail?->updated_at && $payout->created_at) {
                $accountUpdatedAt = $detail->updated_at->format('d M Y, H:i');
                $hoursDiff = $detail->updated_at->diffInHours($payout->created_at, false);
                $recentAccountChange = ($hoursDiff >= 0 && $hoursDiff < 24);
            }
        }

        $recordedBalance = (float) ($seller?->balance ?? 0);
        $ledgerBalance = $this->balanceService->getBreakdown($sellerId)['available_balance'];

        return [
            'is_suspended' => $seller ? $seller->isSuspended() : false,
            'is_email_verified' => $seller ? ($seller->email_verified_at !== null) : false,
            'active_disputes_count' => $activeDisputesCount,
            'active_disputes_amount' => $activeDisputesAmount,
            'recent_account_change' => $recentAccountChange,
            'account_updated_at' => $accountUpdatedAt,
            'recorded_balance' => $recordedBalance,
            'ledger_balance' => $ledgerBalance,
            'balance_matched' => abs($recordedBalance - $ledgerBalance) < 0.01,
        ];
    }

    public function dispatchStatusEmail(int $payoutId, string $eventStatus): void
    {
        $origin = (! app()->runningInConsole() && app()->bound('request') && request())
            ? SendDigitalProductMail::normalizeBaseUrl(request()->getSchemeAndHttpHost())
            : null;

        SendPayoutStatusEmailJob::dispatch($payoutId, $eventStatus, $origin)->afterCommit();
    }

    private function assertAdminTransition(?PayoutTransaction $payout, string $toStatus): void
    {
        if (! $payout) {
            throw new \DomainException('Permintaan payout tidak ditemukan.');
        }

        if (! $this->canTransition($payout->status, $toStatus)) {
            throw new \DomainException("Transisi status payout dari '{$payout->status}' ke '{$toStatus}' tidak diizinkan.");
        }
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function resolveCommissionAmounts(PayoutTransaction $payout): array
    {
        $percent = $payout->commission_percent !== null
            ? (float) $payout->commission_percent
            : (float) PlatformSetting::get('platform_commission_percent', 5);

        $grossAmount = $payout->gross_amount !== null
            ? (float) $payout->gross_amount
            : ($percent < 100 ? ((float) $payout->amount / (1 - ($percent / 100))) : (float) $payout->amount);

        $commission = (float) $payout->commission > 0
            ? (float) $payout->commission
            : ($grossAmount * ($percent / 100));

        return [$grossAmount, $commission];
    }

    private function recordCommissionOnce(PayoutTransaction $payout, int $adminId, float $grossAmount, float $commission): void
    {
        DB::table('platform_commissions')->insertOrIgnore([
            'payout_id' => $payout->id,
            'seller_id' => $payout->user_id,
            'platform_admin_id' => $adminId,
            'amount' => $grossAmount,
            'commission' => $commission,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function storePrivateProof(UploadedFile $proofFile): string
    {
        $extension = strtolower($proofFile->getClientOriginalExtension() ?: $proofFile->extension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$extension;

        return $proofFile->storeAs('payout_proofs', $filename, 'local');
    }

    private function displayCode(PayoutTransaction $payout): string
    {
        return $payout->payout_code ?: ('#'.$payout->id);
    }
}
