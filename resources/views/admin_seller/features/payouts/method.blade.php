@extends("admin_seller.layouts.app")

@section("page_title", __('admin.set_payout_method'))

@push("styles")
<link rel="stylesheet" href="{{ asset('css/pages/payout-method-form.css') }}?v={{ file_exists(public_path('css/pages/payout-method-form.css')) ? filemtime(public_path('css/pages/payout-method-form.css')) : time() }}">
@endpush

@section("content")
<div class="dashboard-payout-method-page">
    <div class="card">
        <h2>{{ __('admin.set_payout_method') }}</h2>
        <p class="method-subtitle">Pilih rekening bank atau e-wallet tujuan untuk pencairan dana penjualan Anda.</p>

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

        <form action="{{ route('admin.payout.method.save') }}" method="POST" data-payout-form>
            @csrf

            @include('admin_seller.features.payouts.partials._method-fields', [
                'methodFieldName' => 'method_type',
                'accountFieldName' => 'account_number',
                'payoutDetail' => $payoutDetail ?? null,
            ])

            <div class="form-group">
                <label for="current_password">Kata Sandi Akun <span class="payout-required">*</span></label>
                <div class="password-input-wrap">
                    <input
                        type="password"
                        id="current_password"
                        name="current_password"
                        class="form-control"
                        placeholder="Konfirmasi kata sandi untuk menyimpan rekening"
                        autocomplete="current-password"
                        required
                    >
                    <button type="button" class="payout-password-toggle" data-toggle-password="current_password" aria-label="Lihat kata sandi">
                        <i class="far fa-eye"></i>
                    </button>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-submit">{{ __('admin.save_payout_method') }}</button>
                <a href="{{ route('admin.payout.index') }}" class="btn-cancel">{{ __('admin.cancel') }}</a>
            </div>
        </form>
    </div>
</div>
@endsection

@push("scripts")
<script src="{{ asset('js/seller-payout-forms.js') }}?v={{ file_exists(public_path('js/seller-payout-forms.js')) ? filemtime(public_path('js/seller-payout-forms.js')) : time() }}"></script>
@endpush
