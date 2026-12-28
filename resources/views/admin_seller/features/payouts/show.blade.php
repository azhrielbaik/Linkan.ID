@extends("admin_seller.layouts.app")

@section("page_title", 'Detail Payout ' . ($payout->payout_code ?? '#' . $payout->id))

@push("styles")
<link rel="stylesheet" href="{{ asset('css/pages/payout-history.css') }}">
@endpush

@section("content")
@php
    $status = $payout->status ?? 'pending';
    [$bgColor, $textColor, $iconClass] = match ($status) {
        'approved', 'completed' => ['#dcfce7', '#16a34a', 'fa-check-circle'],
        'processing' => ['#dbeafe', '#1d4ed8', 'fa-spinner'],
        'on_hold', 'hold' => ['#ffedd5', '#c2410c', 'fa-pause-circle'],
        'cancelled' => ['#f1f5f9', '#475569', 'fa-ban'],
        'rejected', 'failed' => ['#fee2e2', '#dc2626', 'fa-times-circle'],
        default => ['#fef3c7', '#b45309', 'fa-clock'],
    };
    $grossAmount = (float) ($payout->gross_amount ?? $payout->amount);
@endphp

<div class="dashboard-payout-history-page">
    <div class="history-container" style="max-width: 820px;">
        <div class="history-header" style="justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <a href="{{ route('admin.payout.index') }}" style="color: #64748b; text-decoration: none; font-size: 16px;" aria-label="Kembali">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <h2 style="margin: 0;">Detail Payout {{ $payout->payout_code ?? ('#'.$payout->id) }}</h2>
            </div>
            <span style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; border-radius: 9999px; background: {{ $bgColor }}; color: {{ $textColor }}; font-weight: 700; font-size: 13px;">
                <i class="fas {{ $iconClass }}"></i> {{ $payout->status_label }}
            </span>
        </div>

        @if(session('success'))
            <div style="background: #dcfce7; border: 1px solid #bbf7d0; color: #166534; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 14px;">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div style="background: #fee2e2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 14px;">
                {{ session('error') }}
            </div>
        @endif

        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px; margin-bottom: 20px;">
            <h3 style="margin: 0 0 14px 0; font-size: 16px; color: #0f172a;">Ringkasan Pencairan</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; font-size: 14px;">
                <div>
                    <div style="color: #64748b; font-size: 12px;">Nominal Gross</div>
                    <div style="font-weight: 700; color: #0f172a;">Rp {{ number_format($grossAmount, 0, ',', '.') }}</div>
                </div>
                <div>
                    <div style="color: #64748b; font-size: 12px;">Biaya Platform {{ $payout->commission_percent !== null ? '(' . $payout->commission_percent . '%)' : '' }}</div>
                    <div style="font-weight: 700; color: #dc2626;">- Rp {{ number_format((float) ($payout->commission ?? 0), 0, ',', '.') }}</div>
                </div>
                <div>
                    <div style="color: #64748b; font-size: 12px;">Dana Diterima (Net)</div>
                    <div style="font-weight: 800; color: #059669; font-size: 16px;">Rp {{ number_format((float) $payout->amount, 0, ',', '.') }}</div>
                </div>
                <div>
                    <div style="color: #64748b; font-size: 12px;">Rekening Tujuan</div>
                    <div style="font-weight: 700; color: #0f172a;">{{ $payout->method }}{{ $payout->bank_name ? ' ('.$payout->bank_name.')' : '' }}</div>
                    <div style="color: #475569; font-size: 13px;">{{ $payout->account_number }} — a.n {{ $payout->account_name }}</div>
                </div>
                @if($payout->reference_number)
                    <div>
                        <div style="color: #64748b; font-size: 12px;">No. Referensi Bank</div>
                        <div style="font-weight: 700; color: #0f172a;">{{ $payout->reference_number }}</div>
                    </div>
                @endif
            </div>

            @if($payout->admin_notes && in_array($status, ['on_hold', 'hold', 'completed'], true))
                <div style="margin-top: 16px; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 10px; padding: 12px 14px; color: #9a3412; font-size: 13px;">
                    <strong>Catatan Admin:</strong> {{ $payout->admin_notes }}
                </div>
            @endif

            @if($payout->rejection_reason && $status === 'rejected')
                <div style="margin-top: 16px; background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 12px 14px; color: #991b1b; font-size: 13px;">
                    <strong>Alasan Penolakan:</strong> {{ $payout->rejection_reason }}
                </div>
            @endif

            <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 18px;">
                @if($payout->transfer_proof)
                    <a href="{{ route('admin.payout.proof', $payout->id) }}" style="display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 8px; background: #059669; color: #ffffff; text-decoration: none; font-size: 13px; font-weight: 700;">
                        <i class="fas fa-download"></i> Unduh Bukti Transfer
                    </a>
                @endif

                @if($status === 'pending')
                    <form action="{{ route('admin.payout.cancel', $payout->id) }}" method="POST" onsubmit="return confirm('Batalkan pengajuan penarikan ini? Saldo akan dikembalikan ke akun Anda.');">
                        @csrf
                        <button type="submit" style="display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 8px; background: #dc2626; color: #ffffff; border: none; font-size: 13px; font-weight: 700; cursor: pointer;">
                            <i class="fas fa-ban"></i> Batalkan Pengajuan
                        </button>
                    </form>
                @endif

                @if($status === 'rejected')
                    <a href="{{ route('admin.payout.withdraw') }}" style="display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 8px; background: #ff9040; color: #ffffff; text-decoration: none; font-size: 13px; font-weight: 700;">
                        <i class="fas fa-redo"></i> Ajukan Ulang
                    </a>
                @endif

                <a href="{{ route('admin.tickets.index', ['category' => 'payout', 'payout_code' => $payout->payout_code ?? ('#'.$payout->id)]) }}" style="display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 8px; background: #f8fafc; border: 1px solid #cbd5e1; color: #334155; text-decoration: none; font-size: 13px; font-weight: 700;">
                    <i class="fas fa-headset"></i> Tanya Admin
                </a>
            </div>
        </div>

        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px;">
            <h3 style="margin: 0 0 16px 0; font-size: 16px; color: #0f172a;">Timeline Status</h3>
            @if($payout->statusLogs->isEmpty())
                <p style="margin: 0; color: #64748b; font-size: 13px;">Belum ada riwayat perubahan status tercatat.</p>
            @else
                <div style="display: flex; flex-direction: column; gap: 14px; border-left: 2px solid #e2e8f0; padding-left: 16px;">
                    @foreach($payout->statusLogs as $log)
                        <div style="position: relative;">
                            <span style="position: absolute; left: -22px; top: 4px; width: 10px; height: 10px; border-radius: 50%; background: #ff9040; border: 2px solid #ffffff;"></span>
                            <div style="font-weight: 700; font-size: 13px; color: #0f172a;">
                                {{ ucfirst(str_replace('_', ' ', $log->to_status)) }}
                                <span style="font-weight: 400; color: #64748b;">— {{ $log->actor->name ?? 'Sistem' }}</span>
                            </div>
                            <div style="font-size: 12px; color: #94a3b8; margin: 2px 0;">
                                {{ $log->created_at?->format('d M Y, H:i') }}
                            </div>
                            @if($log->note)
                                <div style="font-size: 13px; color: #334155;">{{ $log->note }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

