<dialog id="stockAdjustModal"
        class="sam-dialog"
        aria-labelledby="samTitle"
        closedby="any"
        data-endpoint-template="{{ route('admin.digital-products.adjust-stock', ['id' => '__ID__'], false) }}">
    <div class="sam-head">
        <div>
            <h1 id="samTitle" class="sam-title">Atur Stok</h1>
            <p id="samSubtitle" class="sam-subtitle">Berlaku di Toko &amp; microsite terkait</p>
        </div>
        <button type="button" class="sam-close" data-sam-close aria-label="Tutup">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
    </div>

    <div class="sam-body">
        <div class="sam-limit-toggle" role="group" aria-label="Jenis batas stok">
            <button type="button" class="sam-limit-btn is-active" data-sam-limit="1">Terbatas (Pakai Stok)</button>
            <button type="button" class="sam-limit-btn" data-sam-limit="0">∞ Tak Terbatas</button>
        </div>

        <div id="samUnlimitedNotice" class="sam-unlimited-notice">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            Beralih ke <strong>Tak Terbatas</strong> akan menghapus kuota stok saat ini sehingga produk dapat dibeli tanpa batas.
        </div>

        <div id="samLimitedPanel">
            <div class="sam-summary">
                <div>
                    <span class="sam-stat-label">Stok Saat Ini</span>
                    <span id="samCurrentQty" class="sam-stat-value">0 pcs</span>
                </div>
                <i class="fas fa-arrow-right sam-arrow" aria-hidden="true"></i>
                <div>
                    <span class="sam-stat-label">Stok Akhir</span>
                    <span class="sam-stat-value">
                        <span id="samNextQty">0 pcs</span>
                        <span id="samDeltaBadge" class="sam-stat-delta"></span>
                    </span>
                </div>
            </div>

            <div id="samModeTabs" class="sam-mode-tabs" role="group" aria-label="Mode perubahan stok">
                <button type="button" class="sam-mode-btn is-active" data-sam-mode="add">+ Tambah</button>
                <button type="button" class="sam-mode-btn" data-sam-mode="subtract">- Kurangi</button>
                <button type="button" class="sam-mode-btn" data-sam-mode="set">= Opname</button>
            </div>

            <label id="samAmountLabel" class="sam-label" for="samAmountInput">Jumlah Penambahan</label>
            <div class="sam-stepper">
                <button type="button" class="sam-step-btn" data-sam-step="-1" aria-label="Kurangi angka">−</button>
                <input type="text" id="samAmountInput" class="sam-input" value="0" inputmode="numeric" pattern="[0-9]*" autocomplete="off">
                <button type="button" class="sam-step-btn" data-sam-step="1" aria-label="Tambah angka">+</button>
            </div>

            <div id="samQuickPills" class="sam-pills" role="group" aria-label="Pilihan cepat"></div>
        </div>

        <div>
            <label class="sam-label" for="samReasonInput">Catatan (opsional)</label>
            <input type="text" id="samReasonInput" class="sam-reason" maxlength="255" placeholder="Mis. restock batch baru / koreksi opname">
        </div>

        <div id="samError" class="sam-error" role="alert"></div>

        <div class="sam-footer">
            <button type="button" class="sam-btn-cancel" data-sam-close autofocus>Batal</button>
            <button type="button" class="sam-btn-save" id="samSaveBtn">Simpan Stok</button>
        </div>
    </div>
</dialog>

