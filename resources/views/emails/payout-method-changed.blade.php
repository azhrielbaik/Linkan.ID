<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <title>Pemberitahuan Keamanan Rekening Payout</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f9fafb; padding: 20px; color: #1f2937;">
    @php
        $logoPath = public_path('images/logo-email.png');
        $logoSrc = (isset($message) && method_exists($message, 'embed') && file_exists($logoPath))
            ? $message->embed($logoPath)
            : asset('images/logo-email.png');
    @endphp
    <div style="max-width: 600px; margin: auto; background: #ffffff; border-radius: 10px; padding: 30px; box-shadow: 0 4px 12px rgba(0,0,0,0.06);">
        <div style="text-align: center; margin-bottom: 24px;">
            <img src="{{ $logoSrc }}" alt="Linkan.id" width="140" style="display: inline-block; max-width: 100%; height: auto; border: 0;">
        </div>

        <h2 style="color: #ea580c; margin: 0 0 12px 0; font-size: 20px;">Rekening Payout Anda Diperbarui</h2>
        <p style="margin: 0 0 18px 0; line-height: 1.6; color: #4b5563;">
            Halo {{ $seller->name }}, metode pencairan dana pada akun Linkan.id Anda baru saja diubah.
        </p>

        <div style="background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 8px; padding: 16px; font-size: 14px; line-height: 1.8;">
            <div><strong>Metode:</strong> {{ $methodType }}{{ $bankName ? ' ('.$bankName.')' : '' }}</div>
            <div><strong>Nomor Rekening:</strong> {{ $maskedAccountNumber }}</div>
            <div><strong>Waktu Perubahan:</strong> {{ $changedAt }}</div>
        </div>

        <p style="margin: 18px 0 0 0; font-size: 13px; color: #991b1b; background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 12px 14px;">
            Jika Anda tidak merasa melakukan perubahan ini, segera ganti kata sandi akun Anda dan hubungi admin platform.
        </p>

        <hr style="border: 0; border-top: 1px solid #e5e7eb; margin: 24px 0 16px 0;">
        <p style="font-size: 12px; color: #9ca3af; margin: 0;">Email keamanan otomatis dari Linkan.id.</p>
    </div>
</body>
</html>

