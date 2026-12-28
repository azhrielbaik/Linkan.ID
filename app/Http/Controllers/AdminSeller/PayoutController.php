<?php

namespace App\Http\Controllers\AdminSeller;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminSeller\PayoutWithdrawRequest;
use App\Http\Requests\AdminSeller\SavePayoutMethodRequest;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Models\UserPayoutDetail;
use App\Services\AdminSeller\PayoutService;
use App\Services\PayoutWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class PayoutController extends Controller
{
    public function __construct(
        protected PayoutService $payoutService,
        protected PayoutWorkflowService $workflowService
    ) {}

    public function index()
    {
        $user = Auth::user();
        $data = $this->payoutService->getPayoutOverview($user);
        $data['isPayoutFrozen'] = (bool) PlatformSetting::get('freeze_payouts', 0);
        $data['freezeMessage'] = PlatformSetting::get('freeze_payouts_message') ?: 'Layanan penarikan dana (payout) sedang ditangguhkan sementara oleh sistem untuk audit atau pemeliharaan jaringan perbankan. Anda tetap dapat mengumpulkan saldo dari penjualan produk.';

        return view('admin_seller.features.payouts.index', $data);
    }

    public function showWithdrawForm()
    {
        if ((bool) PlatformSetting::get('freeze_payouts', 0)) {
            $msg = PlatformSetting::get('freeze_payouts_message')
                ?: 'Layanan penarikan dana (payout) sedang ditangguhkan sementara untuk audit sistem atau pemeliharaan jaringan perbankan.';

            return redirect()->route('admin.payout.index')->with('error', $msg);
        }

        $user = Auth::user();
        $data = $this->payoutService->getWithdrawFormSettings($user);

        return view('admin_seller.features.payouts.withdraw', $data);
    }

    public function showPayoutMethodForm()
    {
        $user = Auth::user();
        $data = $this->payoutService->getWithdrawFormSettings($user);

        return view('admin_seller.features.payouts.method', [
            'payoutDetail' => $data['payoutDetail'],
        ]);
    }

    public function savePayoutMethod(SavePayoutMethodRequest $request)
    {
        $user = Auth::user();
        if (! Hash::check((string) $request->validated('current_password'), (string) $user->password)) {
            return back()->withInput()->with('error', 'Kata sandi akun salah. Perubahan rekening dibatalkan demi keamanan.');
        }

        $message = $this->payoutService->savePayoutMethod($user, $request->validated());

        return redirect()->route('admin.payout.index')->with('success', $message);
    }

    public function processWithdrawal(PayoutWithdrawRequest $request)
    {
        if ((bool) PlatformSetting::get('freeze_payouts', 0)) {
            $msg = PlatformSetting::get('freeze_payouts_message')
                ?: 'Layanan penarikan dana (payout) sedang ditangguhkan sementara untuk audit sistem atau pemeliharaan jaringan perbankan.';

            return redirect()->route('admin.payout.index')->with('error', $msg);
        }

        $user = Auth::user();
        $validated = $request->validated();
        if (! Hash::check((string) $validated['current_password'], (string) $user->password)) {
            return back()->withInput()->with('error', 'Kata sandi akun salah. Pengajuan penarikan dibatalkan demi keamanan.');
        }

        if (! UserPayoutDetail::where('user_id', $user->id)->exists()) {
            $this->payoutService->savePayoutMethod($user, [
                'method_type' => $validated['method'],
                'bank_name' => $validated['method'] === 'Bank' ? ($validated['bank_name'] ?? null) : null,
                'account_name' => $validated['account_name'],
                'account_number' => $validated['account_detail'],
            ]);
        }

        try {
            $result = $this->payoutService->processWithdrawal($user, $validated);
        } catch (\DomainException $e) {
            return redirect()->route('admin.payout.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.payout.index')->with('success', $result['message']);
    }

    public function show(Request $request, int $id)
    {
        $payout = PayoutTransaction::with(['statusLogs.actor', 'processor', 'user'])->findOrFail($id);
        abort_if((int) $payout->user_id !== (int) Auth::id(), 403);

        if ($request->wantsJson()) {
            $proofUrl = ! empty($payout->transfer_proof) ? route('admin.payout.proof', $payout->id) : null;

            return response()->json([
                'success' => true,
                'payout' => $this->workflowService->formatDetailPayload($payout, $proofUrl),
            ]);
        }

        return view('admin_seller.features.payouts.show', compact('payout'));
    }

    public function cancel(Request $request, int $id)
    {
        $validated = $request->validate([
            'note' => 'nullable|string|max:500',
        ]);

        try {
            $payout = $this->workflowService->cancelBySeller($id, Auth::user(), $validated['note'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $code = $payout->payout_code ?: ('#'.$payout->id);

        return back()->with('success', "Pengajuan payout {$code} berhasil dibatalkan. Saldo telah dikembalikan.");
    }

    public function downloadProof(int $id)
    {
        $payout = PayoutTransaction::findOrFail($id);
        abort_if((int) $payout->user_id !== (int) Auth::id(), 403);

        return $this->workflowService->downloadProof($payout);
    }
}
