@php
    $logoPath = public_path('images/logo-email.png');
    $logoSrc = (isset($message) && method_exists($message, 'embed') && file_exists($logoPath))
        ? $message->embed($logoPath)
        : asset('images/logo-email.png');
@endphp

<!-- Header with Official Linkan Logo -->
<tr>
    <td align="center" style="background: linear-gradient(135deg, #DE6C20 0%, #c45712 100%); padding: 28px 20px;">
        <div style="display: inline-block; background-color: #ffffff; border-radius: 12px; padding: 10px 20px; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);">
            <img src="{{ $logoSrc }}" alt="Linkan" width="160" style="display: block; width: 160px; max-width: 100%; height: auto; border: 0; outline: none; text-decoration: none;">
        </div>
        @if (! empty($subtitle))
            <p style="margin: 12px 0 0 0; color: rgba(255, 255, 255, 0.92); font-size: 13px; font-weight: 500;">{{ $subtitle }}</p>
        @endif
    </td>
</tr>

