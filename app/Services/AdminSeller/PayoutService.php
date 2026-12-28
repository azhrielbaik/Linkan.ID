<?php

namespace App\Services\AdminSeller;

use App\Jobs\SendPayoutMethodChangedEmailJob;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\UserPayoutDetail;
use App\Services\PayoutWorkflowService;
use Illuminate\Support\Facades\DB;

class PayoutService
{
    public function __construct(
        private readonly SellerBalanceService $balanceService
    ) {}

    /**
     * Get payout overview data for a user (read-only, never mutates users.balance).
     */
    public function getPayoutOverview(User $user): array
    {
        $breakdown = $this->balanceService->getBreakdown((int) $user->id);
        $currentBalance = $breakdown['available_balance'];
        $payoutDetail = UserPayoutDetail::where('user_id', $user->id)->first();
        $feePercent = (float) PlatformSetting::get('platform_commission_percent', 5);
        $feeAmount = $currentBalance * ($feePercent / 100);
        $netPayout = max(0, $currentBalance - $feeAmount);

        return [
            'totalEarnings' => $breakdown['total_earnings'],
            'totalWithdrawn' => $breakdown['total_withdrawn'],
            'heldPayoutAmount' => $breakdown['total_held_payout'],
            'currentBalance' => $currentBalance,
            'platformFeePercent' => $feePercent,
            'platformFeeAmount' => $feeAmount,
            'netPayoutAmount' => $netPayout,
            'frozenDisputeAmount' => $breakdown['frozen_dispute_amount'],
            'payoutDetail' => $payoutDetail,
            'history' => DB::table('payout_transactions')
                ->where('user_id', $user->id)
                ->latest()
                ->paginate(10),
        ];
    }

    /**
     * Get withdraw form settings using the ledger-calculated available balance.
     */
    public function getWithdrawFormSettings(User $user): array
    {
        $currentEarnings = $this->balanceService->getBreakdown((int) $user->id)['available_balance'];

        return [
            'currentEarnings' => $currentEarnings,
            'payoutDetail' => UserPayoutDetail::where('user_id', $user->id)->first(),
            'minWithdraw' => (float) PlatformSetting::get('min_withdraw_amount', 10000),
            'commissionPercent' => (float) PlatformSetting::get('platform_commission_percent', 5),
        ];
    }

    /**
     * Save payout method for a user.
     *
     * @return string Message
     */
    public function savePayoutMethod(User $user, array $data): string
    {
        $payoutDetail = UserPayoutDetail::where('user_id', $user->id)->first();
        $bankName = ($data['method_type'] === 'Bank') ? ($data['bank_name'] ?? null) : null;

        if ($payoutDetail) {
            $payoutDetail->update([
                'method_type' => $data['method_type'],
                'account_name' => $data['account_name'],
                'account_number' => $data['account_number'],
                'bank_name' => $bankName,
            ]);

            SendPayoutMethodChangedEmailJob::dispatch(
                (int) $user->id,
                $data['method_type'],
                $bankName,
                $data['account_number']
            )->afterCommit();

            return 'Pengaturan metode pembayaran berhasil diperbarui!';
        }

        UserPayoutDetail::create([
            'user_id' => $user->id,
            'method_type' => $data['method_type'],
            'account_name' => $data['account_name'],
            'account_number' => $data['account_number'],
            'bank_name' => $bankName,
        ]);

        SendPayoutMethodChangedEmailJob::dispatch(
            (int) $user->id,
            $data['method_type'],
            $bankName,
            $data['account_number']
        )->afterCommit();

        return 'Pengaturan metode pembayaran berhasil disimpan!';
    }

    /**
     * Process withdrawal request using a server-side snapshot of user_payout_details.
     *
     * @return array{success: bool, message: string}
     */
    public function processWithdrawal(User $user, array $data): array
    {
        if ((bool) PlatformSetting::get('freeze_payouts', 0)) {
            $msg = PlatformSetting::get('freeze_payouts_message')
                ?: 'Layanan penarikan dana sedang dibekukan sementara oleh sistem untuk audit atau pemeliharaan perbankan.';
            throw new \DomainException($msg);
        }

        $commissionPercent = (float) PlatformSetting::get('platform_commission_percent', 5);
        $amount = (float) $data['amount_raw'];
        $commission = $amount * ($commissionPercent / 100);
        $amountAfterCommission = $amount - $commission;

        $payout = DB::transaction(function () use ($user, $amount, $commission, $commissionPercent, $amountAfterCommission) {
            $freshUser = DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            if (! $freshUser) {
                throw new \DomainException('Akun penjual tidak ditemukan.');
            }

            $payoutDetail = UserPayoutDetail::where('user_id', $user->id)->first();
            if (! $payoutDetail) {
                throw new \DomainException('Silakan atur metode dan rekening penarikan terlebih dahulu.');
            }

            $breakdown = $this->balanceService->getBreakdown((int) $user->id);
            $frozenDisputeAmount = $breakdown['frozen_dispute_amount'];
            $withdrawableBalance = $breakdown['available_balance'];

            if ($withdrawableBalance < $amount) {
                $err = 'Saldo Anda tidak mencukupi untuk melakukan penarikan ini.';
                if ($frozenDisputeAmount > 0) {
                    $err .= ' (Terdapat dana tertahan sengketa sebesar Rp '.number_format($frozenDisputeAmount, 0, ',', '.').')';
                }
                throw new \DomainException($err);
            }

            $bankName = ($payoutDetail->method_type === 'Bank') ? $payoutDetail->bank_name : null;

            $payout = PayoutTransaction::create([
                'payout_code' => PayoutTransaction::generatePayoutCode(),
                'user_id' => $user->id,
                'amount' => $amountAfterCommission,
                'gross_amount' => $amount,
                'commission' => $commission,
                'commission_percent' => $commissionPercent,
                'method' => $payoutDetail->method_type,
                'account_name' => $payoutDetail->account_name,
                'account_number' => $payoutDetail->account_number,
                'bank_name' => $bankName,
                'status' => 'pending',
            ]);

            $payout->recordStatusLog(null, 'pending', $user, 'Pengajuan penarikan dana baru oleh seller.');

            $this->balanceService->syncCachedBalance((int) $user->id);

            \App\Services\ActivityLogger::log(
                'request_payout',
                "Seller {$user->name} mengajukan penarikan dana {$payout->payout_code} sebesar Rp ".number_format($amount, 0, ',', '.')." via {$payoutDetail->method_type}.",
                [
                    'payout_id' => $payout->id,
                    'payout_code' => $payout->payout_code,
                    'amount' => $amount,
                    'net_amount' => $amountAfterCommission,
                    'method' => $payoutDetail->method_type,
                    'account_name' => $payoutDetail->account_name,
                ],
                $user->id
            );

            return $payout;
        });

        app(PayoutWorkflowService::class)->dispatchStatusEmail((int) $payout->id, 'pending');

        return [
            'success' => true,
            'message' => 'Permintaan penarikan '.$payout->payout_code.' sebesar Rp '.number_format($amount, 0, ',', '.').' berhasil diajukan melalui '.$payout->method.'. Menunggu verifikasi admin platform.',
        ];
    }

    /**
     * Calculate total frozen funds for active disputes defensively.
     */
    public function getFrozenDisputeAmount(int $sellerId): float
    {
        return $this->balanceService->getFrozenDisputeAmount($sellerId);
    }
}
