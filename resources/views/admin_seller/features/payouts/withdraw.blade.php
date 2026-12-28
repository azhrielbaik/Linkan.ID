@extends("admin_seller.layouts.app")

@section("page_title", __('admin.withdraw_funds'))

@push("styles")
<link rel="stylesheet" href="{{ asset('css/pages/withdraw-form.css') }}?v={{ file_exists(public_path('css/pages/withdraw-form.css')) ? filemtime(public_path('css/pages/withdraw-form.css')) : time() }}">
@endpush

@section("content")
@php
    $available = (float) ($currentEarnings ?? 0);
    $minAmount = (float) ($minWithdraw ?? 10000);
    $feePercent = (float) ($commissionPercent ?? 5);
    $canWithdraw = $available >= $minAmount;
    $halfAmount = floor($available / 2);
@endphp

<div class="dashboard-withdraw-page">
    <div class="withdraw-card">
        <div class="withdraw-header">
            <h2>{{ __('admin.withdraw_funds') }}</h2>
            <p class="withdraw-subtitle">
                {{ __('admin.current_balance') }}
                <span class="withdraw-balance-value">Rp {{ number_format($available, 0, ',', '.') }}</span>
            </p>
        </div>

        @if(session('error'))
            <div class="alert-danger">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert-danger">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(!$canWithdraw)
            <div class="payout-notice">
                <strong>Saldo belum mencukupi batas minimum penarikan.</strong><br>
                Minimum penarikan saat ini adalah <strong>Rp {{ number_format($minAmount, 0, ',', '.') }}</strong>.
                @if(!$payoutDetail)
                    Anda tetap dapat <a href="{{ route('admin.payout.method') }}" style="color: #C2410C; font-weight: 700;">mengatur metode penarikan sekarang</a> agar siap dipakai saat saldo mencukupi.
                @endif
            </div>
        @endif

        <form action="{{ route('admin.payout.withdraw.process') }}" method="POST" data-payout-form>
            @csrf

            <div class="form-group">
                <label for="amount">{{ __('admin.amount_to_withdraw') }} <span class="payout-required">*</span></label>
                <input
                    type="text"
                    id="amount"
                    name="amount"
                    class="form-control"
                    placeholder="Rp 0"
                    value="{{ old('amount_raw') ? 'Rp ' . number_format((float) old('amount_raw'), 0, ',', '.') : '' }}"
                    autocomplete="off"
                    inputmode="numeric"
                    data-withdraw-amount
                    data-commission-percent="{{ $feePercent }}"
                    required
                >
                <input type="hidden" id="amount_raw" name="amount_raw" value="{{ old('amount_raw') }}" data-withdraw-amount-raw>
                <small class="payout-hint">
                    Minimum penarikan: <strong>Rp {{ number_format($minAmount, 0, ',', '.') }}</strong> | Potongan komisi platform: <strong>{{ $feePercent }}%</strong>
                </small>

                @if($canWithdraw)
                    <div class="quick-amount-row">
                        <button type="button" class="quick-amount-btn" data-quick-amount="{{ (int) $minAmount }}">Min (Rp {{ number_format($minAmount, 0, ',', '.') }})</button>
                        @if($halfAmount >= $minAmount)
                            <button type="button" class="quick-amount-btn" data-quick-amount="{{ (int) $halfAmount }}">50%</button>
                        @endif
                        <button type="button" class="quick-amount-btn" data-quick-amount="{{ (int) floor($available) }}">Tarik Semua</button>
                    </div>
                @endif
            </div>

            @if($payoutDetail)
                <div class="form-group">
                    <label>{{ __('admin.withdrawal_method') }}</label>
                    <div class="saved-method-box">
                        <div class="saved-method-info">
                            <div class="saved-method-icon">
                                <i class="fas {{ $payoutDetail->method_type === 'Bank' ? 'fa-university' : 'fa-wallet' }}"></i>
                            </div>
                            <div>
                                <div class="saved-method-title">
                                    {{ $payoutDetail->method_type }}{{ $payoutDetail->bank_name ? ' — ' . $payoutDetail->bank_name : '' }}
                                </div>
                                <div class="saved-method-meta">
                                    {{ $payoutDetail->account_number }} · a.n. {{ $payoutDetail->account_name }}
                                </div>
                            </div>
                        </div>
                        <a href="{{ route('admin.payout.method') }}" class="saved-method-change">Ganti</a>
                    </div>
                    <small class="payout-hint">Dana akan dikirim ke rekening tersimpan di atas.</small>
                </div>
            @else
                <div class="payout-notice" style="margin-bottom: 16px;">
                    Belum ada metode penarikan tersimpan. Pilih metode di bawah ini — rekening akan otomatis tersimpan untuk penarikan berikutnya.
                </div>

                @include('admin_seller.features.payouts.partials._method-fields', [
                    'methodFieldName' => 'method',
                    'accountFieldName' => 'account_detail',
                    'payoutDetail' => null,
                ])
            @endif

            <div class="payout-estimate-box">
                <div class="estimate-row">
                    <span>Nominal Penarikan</span>
                    <span data-estimate-gross>Rp 0</span>
                </div>
                <div class="estimate-row">
                    <span>Biaya Platform ({{ $feePercent }}%)</span>
                    <span class="estimate-fee" data-estimate-fee>-Rp 0</span>
                </div>
                <div class="estimate-row">
                    <span>Estimasi Diterima (Net)</span>
                    <span data-estimate-net>Rp 0</span>
                </div>
            </div>

            <div class="form-group">
                <label for="current_password">Kata Sandi Akun <span class="payout-required">*</span></label>
                <div class="password-input-wrap">
                    <input
                        type="password"
                        id="current_password"
                        name="current_password"
                        class="form-control"
                        placeholder="Konfirmasi kata sandi untuk mengajukan penarikan"
                        autocomplete="current-password"
                        required
                    >
                    <button type="button" class="payout-password-toggle" data-toggle-password="current_password" aria-label="Lihat kata sandi">
                        <i class="far fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-submit" {{ $canWithdraw ? '' : 'disabled' }}>
                    {{ __('admin.withdraw_now') }}
                </button>
                <a href="{{ route('admin.payout.index') }}" class="btn-cancel">{{ __('admin.cancel') }}</a>
            </div>
        </form>
    </div>
</div>
@endsection

@push("scripts")
<script src="{{ asset('js/seller-payout-forms.js') }}?v={{ file_exists(public_path('js/seller-payout-forms.js')) ? filemtime(public_path('js/seller-payout-forms.js')) : time() }}"></script>
@endpush
