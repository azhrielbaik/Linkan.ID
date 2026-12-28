<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <title>Status Penarikan Dana {{ $code }}</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f9fafb; padding: 20px; color: #1f2937;">
    @php
        $logoPath = public_path('images/logo-email.png');
        $logoSrc = (isset($message) && method_exists($message, 'embed') && file_exists($logoPath))
            ? $message->embed($logoPath)
            : asset('images/logo-email.png');

        [$accentColor, $heading, $leadText] = match ($eventStatus) {
            'pending' => ['#d97706', 'Pengajuan Penarikan Diterima', 'Permintaan penarikan dana Anda sedang menunggu verifikasi tim keuangan platform.'],
            'on_hold' => ['#ea580c', 'Penarikan Dana Ditahan Sementara', 'Tim keuangan menahan sementara pengajuan ini untuk pemeriksaan tambahan.'],
            'completed', 'approved' => ['#059669', 'Dana Berhasil Ditransfer', 'Penarikan dana Anda telah selesai ditransfer ke rekening tujuan.'],
            'rejected' => ['#dc2626', 'Penarikan Dana Ditolak', 'Permintaan penarikan dana ditolak dan saldo telah dikembalikan ke akun Anda.'],
            default => ['#ff7a00', 'Pembaruan Status Penarikan', 'Status penarikan dana Anda telah diperbarui.'],
        };

        $grossAmount = (float) ($payout->gross_amount ?? $payout->amount);
        $commission = (float) ($payout->commission ?? 0);
        $netAmount = (float) $payout->amount;
        $destination = $payout->method.($payout->bank_name ? ' ('.$payout->bank_name.')' : '').' - '.$payout->account_number.' a.n '.$payout->account_name;
    @endphp

    <div style="max-width: 600px; margin: auto; background: #ffffff; border-radius: 10px; padding: 30px; box-shadow: 0 4px 12px rgba(0,0,0,0.06);">
        <div style="text-align: center; margin-bottom: 24px;">
            <img src="{{ $logoSrc }}" alt="Linkan.id" width="140" style="display: inline-block; max-width: 100%; height: auto; border: 0;">
        </div>

        <h2 style="color: {{ $accentColor }}; margin: 0 0 12px 0; font-size: 20px;">{{ $heading }}</h2>
        <p style="margin: 0 0 20px 0; line-height: 1.6; color: #4b5563;">{{ $leadText }}</p>

        <div style="background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 8px; padding: 16px; font-size: 14px; line-height: 1.8;">
            <div><strong>Kode Payout:</strong> {{ $code }}</div>
            <div><strong>Nominal Gross:</strong> Rp {{ number_format($grossAmount, 0, ',', '.') }}</div>
            <div><strong>Biaya Platform:</strong> Rp {{ number_format($commission, 0, ',', '.') }}</div>
            <div><strong>Dana Diterima (Net):</strong> <strong>Rp {{ number_format($netAmount, 0, ',', '.') }}</strong></div>
            <div><strong>Tujuan Transfer:</strong> {{ $destination }}</div>
            @if(!empty($payout->reference_number))
                <div><strong>No. Referensi Bank:</strong> {{ $payout->reference_number }}</div>
            @endif
        </div>

        @if($eventStatus === 'on_hold' && !empty($payout->admin_notes))
            <div style="margin-top: 16px; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 14px; font-size: 14px; color: #9a3412;">
                <strong>Catatan Admin:</strong><br>{{ $payout->admin_notes }}
            </div>
        @endif

        @if($eventStatus === 'rejected' && !empty($payout->rejection_reason))
            <div style="margin-top: 16px; background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 14px; font-size: 14px; color: #991b1b;">
                <strong>Alasan Penolakan:</strong><br>{{ $payout->rejection_reason }}
            </div>
        @endif

        @if(!empty($detailUrl))
            <div style="text-align: center; margin: 28px 0 8px 0;">
                <a href="{{ $detailUrl }}" target="_blank" style="display: inline-block; padding: 12px 24px; background-color: {{ $accentColor }}; color: #ffffff; text-decoration: none; font-weight: bold; border-radius: 8px;">
                    Lihat Detail &amp; Timeline Payout
                </a>
            </div>
        @endif

        <hr style="border: 0; border-top: 1px solid #e5e7eb; margin: 24px 0 16px 0;">
        <p style="font-size: 12px; color: #9ca3af; margin: 0;">Email ini dikirim otomatis oleh sistem Linkan.id.</p>
    </div>
</body>
</html>

