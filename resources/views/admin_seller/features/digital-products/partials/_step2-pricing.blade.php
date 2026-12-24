<!-- Step 2: Pricing -->
@php
    $isPwyw = old('pricing_type', $product->pricing_type ?? 'fixed') === 'pwyw';
    $isScheduled = (bool) old('is_scheduled', $product->is_scheduled ?? false);
@endphp
<div id="step2-content" class="step-content" style="display: none;">

    <div class="section-label">Pengaturan Harga</div>

    <div class="form-row-box pay-what-want-row">
        <div class="pww-container">
            <div class="pww-info">
                <span class="row-label pww-label">{{ __('admin.allow_pay_what_want') }}</span>
                <span class="pww-desc">Izinkan pembeli menentukan harga sendiri (PWYW)</span>
            </div>
            <input type="hidden" name="pricing_type" id="pricingTypeField" value="{{ $isPwyw ? 'pwyw' : 'fixed' }}">
            <label class="toggle-switch">
                <input type="checkbox" id="pwywToggle" {{ $isPwyw ? 'checked' : '' }} onchange="toggleStorePwyw(this.checked)">
                <span class="toggle-slider"></span>
            </label>
        </div>
    </div>

    <div class="form-row-box">
        <span class="row-label">{{ __('admin.price') }}:</span>
        <input type="text" name="price" id="priceInput" class="row-input" placeholder="Rp 0" value="{{ isset($product) ? 'Rp ' . number_format($product->price, 0, ',', '.') : old('price') }}">
        <input type="hidden" name="price_raw" id="priceRaw" value="{{ isset($product) ? $product->price : old('price_raw', old('price')) }}">
    </div>

    <div class="form-row-box" id="salePriceRow" style="{{ $isPwyw ? 'display: none;' : '' }}">
        <span class="row-label">Harga Diskon (Opsional):</span>
        <input type="text" id="salePriceInput" class="row-input" placeholder="Kosongkan jika tidak diskon" value="{{ old('sale_price_raw', isset($product) && $product->sale_price ? $product->sale_price : '') ? 'Rp ' . number_format((float) old('sale_price_raw', $product->sale_price ?? 0), 0, ',', '.') : '' }}" oninput="syncOptionalRupiah(this, 'salePriceRaw')">
        <input type="hidden" name="sale_price_raw" id="salePriceRaw" value="{{ old('sale_price_raw', isset($product) && $product->sale_price ? $product->sale_price : '') }}">
    </div>

    <div id="pwywBoundsSection" style="{{ $isPwyw ? '' : 'display: none;' }}">
        <div class="form-row-box">
            <span class="row-label">Min. Harga (Rp):</span>
            <input type="text" id="priceMinInput" class="row-input" placeholder="Rp 0" value="{{ old('price_min_raw', isset($product) && $product->price_min !== null ? $product->price_min : '') !== '' ? 'Rp ' . number_format((float) old('price_min_raw', $product->price_min ?? 0), 0, ',', '.') : '' }}" oninput="syncOptionalRupiah(this, 'priceMinRaw')">
            <input type="hidden" name="price_min_raw" id="priceMinRaw" value="{{ old('price_min_raw', $product->price_min ?? '') }}">
        </div>
        <div class="form-row-box">
            <span class="row-label">Maks. Harga (Rp):</span>
            <input type="text" id="priceMaxInput" class="row-input" placeholder="Tak Terbatas" value="{{ old('price_max_raw', isset($product) && $product->price_max !== null ? $product->price_max : '') !== '' ? 'Rp ' . number_format((float) old('price_max_raw', $product->price_max ?? 0), 0, ',', '.') : '' }}" oninput="syncOptionalRupiah(this, 'priceMaxRaw')">
            <input type="hidden" name="price_max_raw" id="priceMaxRaw" value="{{ old('price_max_raw', $product->price_max ?? '') }}">
        </div>
    </div>

    <div class="form-row-box">
        <span class="row-label">{{ __('admin.currency') }}:</span>
        <input type="text" name="currency" class="row-input currency-input-readonly" value="IDR" readonly>
    </div>

    <div class="section-label mt-sub">Jadwal Penayangan (Opsional)</div>
    <div class="form-row-box pay-what-want-row">
        <div class="pww-container">
            <div class="pww-info">
                <span class="row-label pww-label">Aktifkan Jadwal</span>
                <span class="pww-desc">Batasi waktu mulai dan berakhir penjualan produk</span>
            </div>
            <input type="hidden" name="is_scheduled" value="0">
            <label class="toggle-switch">
                <input type="checkbox" name="is_scheduled" value="1" id="scheduleToggle" {{ $isScheduled ? 'checked' : '' }} onchange="toggleStoreSchedule(this.checked)">
                <span class="toggle-slider"></span>
            </label>
        </div>
    </div>

    <div id="storeScheduleFields" style="{{ $isScheduled ? '' : 'display: none;' }}">
        <div class="form-row-box">
            <span class="row-label">Waktu Mulai:</span>
            <input type="datetime-local" name="start_time" class="row-input" value="{{ old('start_time', isset($product) && $product->start_time ? $product->start_time->format('Y-m-d\TH:i') : '') }}">
        </div>
        <div class="form-row-box">
            <span class="row-label">Waktu Akhir:</span>
            <input type="datetime-local" name="end_time" class="row-input" value="{{ old('end_time', isset($product) && $product->end_time ? $product->end_time->format('Y-m-d\TH:i') : '') }}">
        </div>
    </div>

    <div class="section-label mt-sub">Tombol Beli</div>
    <div class="form-row-box">
        <span class="row-label">{{ __('admin.purchase_button') }}:</span>
        <select name="button_text" class="select-dropdown">
            <option value="buy_now" {{ (isset($product) && $product->button_text == 'buy_now') || old('button_text') == 'buy_now' ? 'selected' : '' }}>{{ __('admin.buy_now') }}</option>
            <option value="purchase" {{ (isset($product) && $product->button_text == 'purchase') || old('button_text') == 'purchase' ? 'selected' : '' }}>{{ __('admin.purchase') }}</option>
            <option value="get_now" {{ (isset($product) && $product->button_text == 'get_now') || old('button_text') == 'get_now' ? 'selected' : '' }}>{{ __('admin.get_now') }}</option>
        </select>
    </div>

    <div class="action-buttons space-between">
        <button type="button" class="btn-prev" onclick="prevStep()"><i class="fas fa-arrow-left btn-icon-left"></i> Kembali</button>
        <button type="submit" class="add-product-button" id="btnAddProduct" disabled>{{ isset($product) ? __('admin.save_changes') : __('admin.add_product') }} <i class="fas fa-check btn-icon-right"></i></button>
    </div>
</div>

<script>
function toggleStorePwyw(isPwyw) {
    const typeField = document.getElementById('pricingTypeField');
    const saleRow = document.getElementById('salePriceRow');
    const bounds = document.getElementById('pwywBoundsSection');
    if (typeField) typeField.value = isPwyw ? 'pwyw' : 'fixed';
    if (saleRow) saleRow.style.display = isPwyw ? 'none' : '';
    if (bounds) bounds.style.display = isPwyw ? '' : 'none';
}

function toggleStoreSchedule(isScheduled) {
    const fields = document.getElementById('storeScheduleFields');
    if (fields) fields.style.display = isScheduled ? '' : 'none';
}

function syncOptionalRupiah(input, hiddenId) {
    const digits = (input.value || '').replace(/[^\d]/g, '');
    const hidden = document.getElementById(hiddenId);
    if (hidden) hidden.value = digits;
    if (digits === '') {
        input.value = '';
        return;
    }
    input.value = 'Rp ' + digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}
</script>
