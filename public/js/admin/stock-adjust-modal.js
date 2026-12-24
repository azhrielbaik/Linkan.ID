(function () {
    'use strict';

    const MAX_STOCK = 10000000;

    const state = {
        productId: null,
        title: '',
        micrositeCount: 0,
        wasLimited: true,
        isLimited: true,
        currentQty: 0,
        mode: 'add',
        amount: 0,
        saving: false,
    };

    function getDialog() {
        return document.getElementById('stockAdjustModal');
    }

    function setError(message) {
        const el = document.getElementById('samError');
        if (!el) return;
        if (!message) {
            el.style.display = 'none';
            el.textContent = '';
            return;
        }
        el.textContent = message;
        el.style.display = 'block';
    }

    function formatStockText(qty) {
        return `${qty.toLocaleString('id-ID')} pcs`;
    }

    function computeResult() {
        if (!state.isLimited) {
            return { nextQty: null, delta: null, error: '' };
        }
        const effectiveMode = state.wasLimited ? state.mode : 'set';
        const amount = Math.max(0, state.amount);

        if (effectiveMode === 'subtract') {
            if (amount > state.currentQty) {
                return {
                    nextQty: state.currentQty - amount,
                    delta: -amount,
                    error: `Pengurangan melebihi stok saat ini (${state.currentQty} pcs). Stok tidak boleh minus.`,
                };
            }
            return { nextQty: state.currentQty - amount, delta: -amount, error: '' };
        }

        if (effectiveMode === 'set') {
            if (amount > MAX_STOCK) {
                return { nextQty: amount, delta: amount - state.currentQty, error: 'Total stok melebihi batas maksimal (10.000.000).' };
            }
            return { nextQty: amount, delta: amount - state.currentQty, error: '' };
        }

        if (state.currentQty + amount > MAX_STOCK) {
            return { nextQty: state.currentQty + amount, delta: amount, error: 'Total stok melebihi batas maksimal (10.000.000).' };
        }

        return { nextQty: state.currentQty + amount, delta: amount, error: '' };
    }

    function renderQuickPills() {
        const container = document.getElementById('samQuickPills');
        if (!container) return;
        container.innerHTML = '';

        const effectiveMode = state.wasLimited ? state.mode : 'set';
        let presets = [];
        if (effectiveMode === 'add') {
            presets = [
                { label: '+1', apply: () => state.amount + 1 },
                { label: '+5', apply: () => state.amount + 5 },
                { label: '+10', apply: () => state.amount + 10 },
                { label: '+25', apply: () => state.amount + 25 },
                { label: 'Reset', apply: () => 0 },
            ];
        } else if (effectiveMode === 'subtract') {
            presets = [
                { label: '-1', apply: () => state.amount + 1 },
                { label: '-5', apply: () => state.amount + 5 },
                { label: '-10', apply: () => state.amount + 10 },
                { label: `Habiskan (${state.currentQty})`, apply: () => state.currentQty },
                { label: 'Reset', apply: () => 0 },
            ];
        } else {
            presets = [
                { label: '0', apply: () => 0 },
                { label: '10', apply: () => 10 },
                { label: '25', apply: () => 25 },
                { label: '50', apply: () => 50 },
                { label: 'Reset', apply: () => state.wasLimited ? state.currentQty : 0 },
            ];
        }

        presets.forEach(item => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'sam-pill';
            btn.textContent = item.label;
            btn.addEventListener('click', () => {
                state.amount = Math.max(0, Math.min(MAX_STOCK, item.apply()));
                syncUI();
            });
            container.appendChild(btn);
        });
    }

    function syncUI() {
        const titleEl = document.getElementById('samTitle');
        const subtitleEl = document.getElementById('samSubtitle');
        const unlimitedNotice = document.getElementById('samUnlimitedNotice');
        const limitedPanel = document.getElementById('samLimitedPanel');
        const modeTabs = document.getElementById('samModeTabs');
        const amountLabel = document.getElementById('samAmountLabel');
        const amountInput = document.getElementById('samAmountInput');
        const currentQtyEl = document.getElementById('samCurrentQty');
        const nextQtyEl = document.getElementById('samNextQty');
        const deltaEl = document.getElementById('samDeltaBadge');
        const saveBtn = document.getElementById('samSaveBtn');

        if (titleEl) titleEl.textContent = state.title ? `Atur Stok — ${state.title}` : 'Atur Stok';
        if (subtitleEl) {
            subtitleEl.textContent = state.micrositeCount > 0
                ? `Berlaku di Toko & ${state.micrositeCount} microsite terkait`
                : 'Berlaku di Toko (belum terpasang di microsite)';
        }

        document.querySelectorAll('[data-sam-limit]').forEach(btn => {
            const isBtnLimited = btn.dataset.samLimit === '1';
            btn.classList.toggle('is-active', isBtnLimited === state.isLimited);
        });

        if (unlimitedNotice) {
            unlimitedNotice.style.display = (!state.isLimited && state.wasLimited) ? 'block' : 'none';
        }
        if (limitedPanel) {
            limitedPanel.style.display = state.isLimited ? 'block' : 'none';
        }
        if (modeTabs) {
            modeTabs.style.display = state.wasLimited ? 'grid' : 'none';
        }

        const effectiveMode = state.wasLimited ? state.mode : 'set';
        document.querySelectorAll('[data-sam-mode]').forEach(btn => {
            btn.classList.toggle('is-active', btn.dataset.samMode === effectiveMode);
        });

        if (amountLabel) {
            amountLabel.textContent = effectiveMode === 'add'
                ? 'Jumlah Penambahan'
                : effectiveMode === 'subtract'
                    ? 'Jumlah Pengurangan'
                    : (state.wasLimited ? 'Stok Akhir (Opname)' : 'Stok Awal');
        }

        if (amountInput && amountInput.value !== String(state.amount)) {
            amountInput.value = String(state.amount);
        }

        if (currentQtyEl) {
            currentQtyEl.textContent = state.wasLimited ? formatStockText(state.currentQty) : '∞ Tak Terbatas';
        }

        const { nextQty, delta, error } = computeResult();
        if (nextQtyEl) {
            nextQtyEl.textContent = state.isLimited ? formatStockText(Math.max(0, nextQty ?? 0)) : '∞ Tak Terbatas';
        }
        if (deltaEl) {
            deltaEl.className = 'sam-stat-delta';
            if (!state.isLimited || delta === null || delta === 0) {
                deltaEl.textContent = '';
            } else if (delta > 0) {
                deltaEl.classList.add('is-pos');
                deltaEl.textContent = `(+${delta})`;
            } else {
                deltaEl.classList.add('is-neg');
                deltaEl.textContent = `(${delta})`;
            }
        }

        setError(error);
        if (saveBtn) {
            saveBtn.disabled = state.saving || Boolean(error);
            saveBtn.textContent = state.saving ? 'Menyimpan...' : 'Simpan Stok';
        }

        renderQuickPills();
    }

    function openStockAdjustModal(options) {
        const dialog = getDialog();
        if (!dialog || !options || !options.productId) return;

        state.productId = Number(options.productId);
        state.title = options.title || '';
        state.micrositeCount = Math.max(0, parseInt(options.micrositeCount ?? 0, 10) || 0);
        state.wasLimited = Boolean(options.hasQuantityLimit);
        state.isLimited = state.wasLimited;
        state.currentQty = state.wasLimited ? Math.max(0, parseInt(options.quantity ?? 0, 10) || 0) : 0;
        state.mode = state.wasLimited ? 'add' : 'set';
        state.amount = 0;
        state.saving = false;

        const reasonInput = document.getElementById('samReasonInput');
        if (reasonInput) reasonInput.value = '';

        syncUI();

        if (!dialog.open && typeof dialog.showModal === 'function') {
            dialog.showModal();
        }
    }

    function updateBadgesFromPayload(payload) {
        const pid = String(payload.product_id);
        const triggers = document.querySelectorAll(`[data-stock-adjust-id="${pid}"]`);
        triggers.forEach(btn => {
            btn.dataset.hasQuantityLimit = payload.has_quantity_limit ? '1' : '0';
            btn.dataset.quantity = payload.has_quantity_limit ? String(payload.stock_after ?? 0) : '';
        });

        document.querySelectorAll(`[data-stock-badge-id="${pid}"]`).forEach(badge => {
            badge.textContent = payload.label;
            badge.classList.remove('is-in_stock', 'is-low_stock', 'is-out_of_stock', 'is-unlimited');
            badge.classList.add(`is-${payload.status}`);
            badge.dataset.stockStatus = payload.status;
        });

        document.querySelectorAll(`[data-stock-card-id="${pid}"]`).forEach(card => {
            card.dataset.stockStatus = payload.status;
        });

        if (Array.isArray(window._tokoProducts)) {
            window._tokoProducts = window._tokoProducts.map(item => {
                if (Number(item.id) !== Number(payload.product_id)) return item;
                return {
                    ...item,
                    has_quantity_limit: Boolean(payload.has_quantity_limit),
                    quantity: payload.has_quantity_limit ? payload.stock_after : null,
                };
            });
        }
    }

    async function submitStockAdjustment() {
        const dialog = getDialog();
        if (!dialog || state.saving) return;

        const { error } = computeResult();
        if (error) {
            setError(error);
            return;
        }

        const template = dialog.dataset.endpointTemplate || '/admin/digital-products/__ID__/adjust-stock';
        const endpoint = template.replace('__ID__', encodeURIComponent(state.productId));
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const reasonInput = document.getElementById('samReasonInput');

        const body = {
            has_quantity_limit: state.isLimited ? 1 : 0,
            reason: reasonInput ? reasonInput.value.trim() : null,
        };
        if (state.isLimited) {
            body.mode = state.wasLimited ? state.mode : 'set';
            body.amount = state.amount;
        }

        state.saving = true;
        syncUI();

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok || !data.success) {
                const msg = data.errors
                    ? Object.values(data.errors).flat().join(' ')
                    : (data.message || 'Gagal memperbarui stok.');
                setError(msg);
                state.saving = false;
                syncUI();
                return;
            }

            state.saving = false;
            dialog.close();
            updateBadgesFromPayload(data);
            window.dispatchEvent(new CustomEvent('stock:updated', { detail: data }));

            if (typeof window.showSuccessToast === 'function') {
                window.showSuccessToast(data.message || 'Stok berhasil diperbarui!');
            }
        } catch (err) {
            console.error(err);
            setError('Gagal menghubungi server. Silakan coba lagi.');
            state.saving = false;
            syncUI();
        }
    }

    function openFromTrigger(trigger) {
        if (!trigger) return;
        openStockAdjustModal({
            productId: trigger.dataset.stockAdjustId,
            title: trigger.dataset.productTitle || '',
            hasQuantityLimit: trigger.dataset.hasQuantityLimit === '1',
            quantity: trigger.dataset.quantity === '' ? 0 : Number(trigger.dataset.quantity),
            micrositeCount: Number(trigger.dataset.micrositeCount || 0),
        });
    }

    function checkAutoOpenDeepLink() {
        const params = new URLSearchParams(window.location.search);
        const adjustId = params.get('adjust_stock');
        if (!adjustId) return;

        const trigger = document.querySelector(`[data-stock-adjust-id="${CSS.escape(adjustId)}"]`);
        if (!trigger) return;

        openFromTrigger(trigger);
        params.delete('adjust_stock');
        const nextQuery = params.toString();
        const nextUrl = window.location.pathname + (nextQuery ? `?${nextQuery}` : '') + window.location.hash;
        window.history.replaceState(null, '', nextUrl);
    }

    function bindEvents() {
        if (window._stockAdjustModalBound) return;
        window._stockAdjustModalBound = true;

        document.addEventListener('click', function (e) {
            const trigger = e.target.closest('[data-stock-adjust-id]');
            if (trigger) {
                e.preventDefault();
                e.stopPropagation();
                openFromTrigger(trigger);
                return;
            }

            if (e.target.closest('[data-sam-close]')) {
                const dialog = getDialog();
                if (dialog && dialog.open) dialog.close();
                return;
            }

            const limitBtn = e.target.closest('[data-sam-limit]');
            if (limitBtn) {
                state.isLimited = limitBtn.dataset.samLimit === '1';
                if (state.isLimited && !state.wasLimited) {
                    state.mode = 'set';
                }
                syncUI();
                return;
            }

            const modeBtn = e.target.closest('[data-sam-mode]');
            if (modeBtn) {
                state.mode = modeBtn.dataset.samMode;
                if (state.mode === 'set') {
                    state.amount = state.currentQty;
                } else {
                    state.amount = 0;
                }
                syncUI();
                return;
            }

            const stepBtn = e.target.closest('[data-sam-step]');
            if (stepBtn) {
                const delta = parseInt(stepBtn.dataset.samStep, 10) || 0;
                state.amount = Math.max(0, Math.min(MAX_STOCK, state.amount + delta));
                syncUI();
                return;
            }

            if (e.target.closest('#samSaveBtn')) {
                submitStockAdjustment();
            }
        });

        document.addEventListener('input', function (e) {
            if (e.target.id !== 'samAmountInput') return;
            const digitsOnly = e.target.value.replace(/\D/g, '');
            e.target.value = digitsOnly;
            state.amount = digitsOnly === '' ? 0 : Math.min(MAX_STOCK, parseInt(digitsOnly, 10) || 0);
            syncUI();
        });

        // Light-dismiss fallback for browsers without closedby
        if (!('closedBy' in HTMLDialogElement.prototype)) {
            let pressedOutside = false;
            const isOutside = (e, dialog) => {
                const r = dialog.getBoundingClientRect();
                return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
            };
            document.addEventListener('pointerdown', (e) => {
                const dialog = getDialog();
                pressedOutside = Boolean(dialog && dialog.open && isOutside(e, dialog));
            });
            document.addEventListener('pointerup', (e) => {
                const dialog = getDialog();
                if (pressedOutside && dialog && dialog.open && isOutside(e, dialog)) dialog.close();
                pressedOutside = false;
            });
        }
    }

    window.openStockAdjustModal = openStockAdjustModal;

    bindEvents();
    document.addEventListener('DOMContentLoaded', checkAutoOpenDeepLink);
    document.addEventListener('turbo:load', checkAutoOpenDeepLink);
})();

