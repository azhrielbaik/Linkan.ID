@php
    $methodFieldName = $methodFieldName ?? 'method_type';
    $accountFieldName = $accountFieldName ?? 'account_number';
    $selectedMethod = old($methodFieldName, $payoutDetail->method_type ?? '');
    $selectedAccountName = old('account_name', $payoutDetail->account_name ?? '');
    $selectedAccountNumber = old($accountFieldName, $payoutDetail->account_number ?? '');
    $selectedBankName = old('bank_name', $payoutDetail->bank_name ?? '');
    $bankPresets = [
        'BCA',
        'BRI',
        'BNI',
        'Mandiri',
        'BSI',
        'CIMB Niaga',
        'Permata',
        'BTN',
        'SeaBank',
        'Bank Jago',
        'Danamon',
        'OCBC NISP',
    ];
    $isCustomBank = $selectedBankName !== '' && ! in_array($selectedBankName, $bankPresets, true);
    $presetValue = $isCustomBank ? '__other__' : $selectedBankName;
@endphp

<div class="form-group">
    <label for="payout_method_select">{{ __('admin.withdrawal_method') }} <span class="payout-required">*</span></label>
    <select id="payout_method_select" name="{{ $methodFieldName }}" class="form-control" required data-payout-method-select>
        <option value="">-- {{ __('admin.select_method') }} --</option>
        <option value="Bank" {{ $selectedMethod === 'Bank' ? 'selected' : '' }}>{{ __('admin.via_bank') }} (BCA, BRI, BNI, Mandiri, dll.)</option>
        <option value="DANA" {{ $selectedMethod === 'DANA' ? 'selected' : '' }}>DANA</option>
        <option value="ShopeePay" {{ $selectedMethod === 'ShopeePay' ? 'selected' : '' }}>ShopeePay</option>
    </select>
</div>

<div class="form-group" id="bank_name_group" data-bank-group style="{{ $selectedMethod === 'Bank' ? '' : 'display: none;' }}">
    <label for="bank_preset_select">{{ __('admin.bank_name') }} <span class="payout-required">*</span></label>
    <select id="bank_preset_select" class="form-control" data-bank-preset>
        <option value="">-- Pilih Nama Bank --</option>
        @foreach($bankPresets as $bank)
            <option value="{{ $bank }}" {{ $presetValue === $bank ? 'selected' : '' }}>{{ $bank }}</option>
        @endforeach
        <option value="__other__" {{ $isCustomBank ? 'selected' : '' }}>Bank Lainnya</option>
    </select>
    <input
        type="text"
        id="bank_name"
        name="bank_name"
        class="form-control payout-bank-custom"
        value="{{ $selectedBankName }}"
        placeholder="Masukkan nama bank (contoh: Bank Kaltim)"
        data-bank-input
        style="{{ $isCustomBank ? 'margin-top: 10px;' : 'display: none; margin-top: 10px;' }}"
    >
</div>

<div class="form-group">
    <label for="account_name">{{ __('admin.account_name') }} <span class="payout-required">*</span></label>
    <input
        type="text"
        id="account_name"
        name="account_name"
        class="form-control"
        value="{{ $selectedAccountName }}"
        placeholder="{{ __('admin.account_name_placeholder') }}"
        required
    >
</div>

<div class="form-group">
    <label for="account_number_input" data-account-label>
        {{ $selectedMethod === 'Bank' ? 'Nomor Rekening Bank' : (in_array($selectedMethod, ['DANA', 'ShopeePay'], true) ? 'Nomor HP Terdaftar '.$selectedMethod : __('admin.account_number_phone')) }}
        <span class="payout-required">*</span>
    </label>
    <input
        type="text"
        id="account_number_input"
        name="{{ $accountFieldName }}"
        class="form-control"
        value="{{ $selectedAccountNumber }}"
        placeholder="{{ $selectedMethod === 'Bank' ? 'Contoh: 1234567890' : (in_array($selectedMethod, ['DANA', 'ShopeePay'], true) ? 'Contoh: 081234567890' : __('admin.account_number_placeholder')) }}"
        inputmode="numeric"
        data-account-input
        required
    >
</div>

