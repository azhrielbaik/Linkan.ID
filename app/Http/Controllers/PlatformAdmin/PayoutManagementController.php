<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\PayoutTransaction;
use App\Models\PlatformSetting;
use App\Services\PayoutWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayoutManagementController extends Controller
{
    public function __construct(
        private readonly PayoutWorkflowService $workflowService
    ) {}

    public function index(Request $request)
    {
        $tab = $request->input('tab', 'all');
        $search = $request->input('search');
        $method = $request->input('method');
        $startDate = $request->input('start_date') ?: $request->input('date', '');
        $endDate = $request->input('end_date', '');

        $payouts = $this->buildFilteredQuery($request)->paginate(15)->withQueryString();
        $riskBadgesByPayout = $this->buildTableRiskBadges($payouts->getCollection());

        $totalPendingCount = PayoutTransaction::where('status', 'pending')->count();
        $totalPendingAmount = PayoutTransaction::where('status', 'pending')->sum('amount');

        $totalProcessingCount = PayoutTransaction::where('status', 'processing')->count();
        $totalOnHoldCount = PayoutTransaction::where('status', 'on_hold')->count();

        $totalApprovedCount = PayoutTransaction::whereIn('status', ['approved', 'completed'])->count();
        $totalApprovedAmount = PayoutTransaction::whereIn('status', ['approved', 'completed'])->sum('amount');

        $totalRejectedCount = PayoutTransaction::where('status', 'rejected')->count();
        $totalCancelledCount = PayoutTransaction::where('status', 'cancelled')->count();

        $totalCommissionEarned = DB::table('platform_commissions')->sum('commission');
        $commissionPercent = (float) PlatformSetting::get('platform_commission_percent', 5);

        return view('platformadmin.payouts', compact(
            'payouts',
            'riskBadgesByPayout',
            'tab',
            'search',
            'method',
            'startDate',
            'endDate',
            'totalPendingCount',
            'totalPendingAmount',
            'totalProcessingCount',
            'totalOnHoldCount',
            'totalApprovedCount',
            'totalApprovedAmount',
            'totalRejectedCount',
            'totalCancelledCount',
            'totalCommissionEarned',
            'commissionPercent'
        ));
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->buildFilteredQuery($request)->get();
        $filename = 'rekonsiliasi-payout-'.now()->format('Ymd-His').'.csv';

        $columns = [
            'Kode Payout',
            'Tanggal Pengajuan',
            'Nama Seller',
            'Email Seller',
            'Metode',
            'Bank',
            'Nama Rekening',
            'No. Rekening',
            'Nominal Gross (IDR)',
            'Komisi (%)',
            'Komisi (IDR)',
            'Nominal Net (IDR)',
            'Status',
            'No. Referensi Bank',
            'Catatan Admin',
            'Alasan Penolakan',
            'Diproses Oleh',
            'Selesai Pada',
        ];

        $callback = function () use ($rows, $columns) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $columns);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $this->safeCsvCell($row->payout_code ?: ('#'.$row->id)),
                    $row->created_at?->format('Y-m-d H:i:s'),
                    $this->safeCsvCell($row->user->name ?? '-'),
                    $this->safeCsvCell($row->user->email ?? '-'),
                    $this->safeCsvCell($row->method),
                    $this->safeCsvCell($row->bank_name ?? '-'),
                    $this->safeCsvCell($row->account_name ?? '-'),
                    $this->safeCsvCell($row->account_number ?? '-'),
                    (float) ($row->gross_amount ?? $row->amount),
                    $row->commission_percent !== null ? (float) $row->commission_percent : '',
                    (float) ($row->commission ?? 0),
                    (float) $row->amount,
                    $row->status,
                    $this->safeCsvCell($row->reference_number ?? ''),
                    $this->safeCsvCell($row->admin_notes ?? ''),
                    $this->safeCsvCell($row->rejection_reason ?? ''),
                    $this->safeCsvCell($row->processor->name ?? ''),
                    $row->completed_at?->format('Y-m-d H:i:s') ?? '',
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildFilteredQuery(Request $request): Builder
    {
        $query = PayoutTransaction::with(['user', 'processor'])->latest();

        $tab = $request->input('tab', 'all');
        match ($tab) {
            'pending', 'processing', 'on_hold', 'rejected', 'cancelled' => $query->where('status', $tab),
            'completed', 'approved' => $query->whereIn('status', ['approved', 'completed']),
            default => null,
        };

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('payout_code', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhere('account_name', 'like', "%{$search}%")
                    ->orWhere('account_number', 'like', "%{$search}%")
                    ->orWhere('method', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($method = $request->input('method')) {
            $query->where('method', $method);
        }

        $startDate = $request->input('start_date') ?: $request->input('date', '');
        $endDate = $request->input('end_date', '');

        if ($startDate && $endDate) {
            $query->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate);
        } elseif ($startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        } elseif ($endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        return $query;
    }

    /**
     * @return array<int, array<int, array{label: string, tone: string}>>
     */
    private function buildTableRiskBadges($payouts): array
    {
        $sellerIds = $payouts->pluck('user_id')->filter()->unique()->values()->all();
        if (empty($sellerIds)) {
            return [];
        }

        $disputeCounts = Schema::hasTable('disputes')
            ? DB::table('disputes')
                ->whereIn('seller_id', $sellerIds)
                ->whereIn('status', ['pending', 'under_review'])
                ->groupBy('seller_id')
                ->selectRaw('seller_id, COUNT(*) as total')
                ->pluck('total', 'seller_id')
                ->all()
            : [];

        $payoutDetailUpdated = Schema::hasTable('user_payout_details')
            ? DB::table('user_payout_details')
                ->whereIn('user_id', $sellerIds)
                ->pluck('updated_at', 'user_id')
                ->all()
            : [];

        $badges = [];
        foreach ($payouts as $payout) {
            $items = [];
            if ($payout->user && $payout->user->isSuspended()) {
                $items[] = ['label' => 'Akun Tersuspend', 'tone' => 'danger'];
            }
            if (($disputeCounts[$payout->user_id] ?? 0) > 0) {
                $items[] = ['label' => 'Sengketa Aktif ('.$disputeCounts[$payout->user_id].')', 'tone' => 'danger'];
            }
            $updatedRaw = $payoutDetailUpdated[$payout->user_id] ?? null;
            if ($updatedRaw && $payout->created_at) {
                $updatedAt = \Carbon\Carbon::parse($updatedRaw);
                $hoursDiff = $updatedAt->diffInHours($payout->created_at, false);
                if ($hoursDiff >= 0 && $hoursDiff < 24) {
                    $items[] = ['label' => 'Rekening <24j', 'tone' => 'warning'];
                }
            }
            $badges[$payout->id] = $items;
        }

        return $badges;
    }

    private function safeCsvCell(mixed $value): string
    {
        $str = (string) $value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    public function show(int $id)
    {
        $payout = PayoutTransaction::with(['user', 'processor', 'statusLogs.actor'])->findOrFail($id);
        $proofUrl = ! empty($payout->transfer_proof) ? route('platform-admin.payouts.proof', $payout->id) : null;

        return response()->json([
            'success' => true,
            'payout' => $this->workflowService->formatDetailPayload($payout, $proofUrl),
        ]);
    }

    public function downloadProof(int $id)
    {
        $payout = PayoutTransaction::findOrFail($id);

        return $this->workflowService->downloadProof($payout);
    }

    public function startProcessing(int $id)
    {
        try {
            $payout = $this->workflowService->startProcessing($id, Auth::user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $code = $payout->payout_code ?: ('#'.$payout->id);

        return back()->with('success', "Payout {$code} sekarang berstatus Sedang Diproses.");
    }

    public function hold(Request $request, int $id)
    {
        $validated = $request->validate([
            'admin_notes' => 'required|string|max:1000',
        ], [
            'admin_notes.required' => 'Alasan/catatan penahanan dana wajib diisi.',
        ]);

        try {
            $payout = $this->workflowService->holdByAdmin($id, Auth::user(), $validated['admin_notes']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $code = $payout->payout_code ?: ('#'.$payout->id);

        return back()->with('success', "Payout {$code} berhasil ditahan sementara dan catatan telah dikirim ke seller.");
    }

    public function complete(Request $request, int $id)
    {
        $validated = $request->validate([
            'admin_password' => 'required|string',
            'reference_number' => 'required|string|max:120',
            'transfer_proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'admin_notes' => 'nullable|string|max:1000',
        ], [
            'admin_password.required' => 'Password admin wajib dimasukkan untuk menyelesaikan transfer.',
            'reference_number.required' => 'Nomor referensi transfer bank wajib diisi.',
            'transfer_proof.required' => 'Bukti transfer (JPG, PNG, atau PDF maks. 5 MB) wajib diunggah.',
            'transfer_proof.mimes' => 'Bukti transfer hanya mendukung format JPG, JPEG, PNG, atau PDF.',
            'transfer_proof.max' => 'Ukuran bukti transfer maksimal 5 MB.',
        ]);

        if (! Hash::check($validated['admin_password'], Auth::user()->password)) {
            return back()->with('error', __('platform.invalid_payout_password'));
        }

        try {
            $payout = $this->workflowService->completeByAdmin(
                $id,
                Auth::user(),
                $validated['reference_number'],
                $request->file('transfer_proof'),
                $validated['admin_notes'] ?? null
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $code = $payout->payout_code ?: ('#'.$payout->id);

        return back()->with('success', "Payout {$code} selesai ditransfer dan bukti transfer sudah tersedia bagi seller.");
    }

    public function approve(Request $request, int $id)
    {
        $request->validate([
            'admin_password' => 'required|string',
        ], [
            'admin_password.required' => 'Password admin wajib dimasukkan untuk mengonfirmasi persetujuan penarikan dana.',
        ]);

        if (! Hash::check($request->input('admin_password'), Auth::user()->password)) {
            return back()->with('error', __('platform.invalid_payout_password'));
        }

        try {
            $payout = $this->workflowService->approveLegacyByAdmin($id, Auth::user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Permintaan penarikan sebesar Rp '.number_format((float) $payout->amount, 0, ',', '.').' berhasil disetujui.');
    }

    public function reject(Request $request, int $id)
    {
        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
        ]);

        try {
            $payout = $this->workflowService->rejectByAdmin($id, Auth::user(), $validated['rejection_reason']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $refundAmount = (float) ($payout->gross_amount ?? $payout->amount);

        return back()->with('success', 'Permintaan penarikan berhasil ditolak. Saldo Rp '.number_format($refundAmount, 0, ',', '.').' telah dikembalikan ke akun seller.');
    }
}
