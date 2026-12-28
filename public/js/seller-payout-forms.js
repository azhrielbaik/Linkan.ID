(function () {
    'use strict';

    function formatRupiah(digits) {
        const clean = String(digits || '').replace(/[^\d]/g, '');
        if (!clean) {
            return '';
        }

        return 'Rp ' + clean.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function initMethodFields(root) {
        const methodSelect = root.querySelector('[data-payout-method-select]');
        if (!methodSelect) {
            return;
        }

        const bankGroup = root.querySelector('[data-bank-group]');
        const bankPreset = root.querySelector('[data-bank-preset]');
        const bankInput = root.querySelector('[data-bank-input]');
        const accountLabel = root.querySelector('[data-account-label]');
        const accountInput = root.querySelector('[data-account-input]');

        function syncBankInput() {
            if (!bankPreset || !bankInput || methodSelect.value !== 'Bank') {
                return;
            }

            if (bankPreset.value === '__other__') {
                bankInput.style.display = 'block';
                bankInput.setAttribute('required', 'required');
            } else {
                bankInput.style.display = 'none';
                bankInput.removeAttribute('required');
                bankInput.value = bankPreset.value;
            }
        }

        function syncMethodUI() {
            const method = methodSelect.value;
            const isBank = method === 'Bank';

            if (bankGroup) {
                bankGroup.style.display = isBank ? 'block' : 'none';
            }
            if (bankPreset) {
                if (isBank) {
                    bankPreset.setAttribute('required', 'required');
                } else {
                    bankPreset.removeAttribute('required');
                }
            }
            if (bankInput) {
                if (isBank) {
                    syncBankInput();
                } else {
                    bankInput.style.display = 'none';
                    bankInput.removeAttribute('required');
                    bankInput.value = '';
                }
            }

            if (accountLabel) {
                const text = isBank
                    ? 'Nomor Rekening Bank'
                    : (method === 'DANA' || method === 'ShopeePay')
                        ? `Nomor HP Terdaftar ${method}`
                        : 'Nomor Rekening / HP';
                accountLabel.textContent = text + ' ';
                const star = document.createElement('span');
                star.className = 'payout-required';
                star.textContent = '*';
                accountLabel.appendChild(star);
            }

            if (accountInput) {
                accountInput.placeholder = isBank
                    ? 'Contoh: 1234567890'
                    : (method === 'DANA' || method === 'ShopeePay')
                        ? 'Contoh: 081234567890'
                        : 'Masukkan nomor rekening atau nomor HP';
            }
        }

        methodSelect.addEventListener('change', syncMethodUI);
        if (bankPreset) {
            bankPreset.addEventListener('change', function () {
                if (bankPreset.value === '__other__' && bankInput) {
                    bankInput.value = '';
                    bankInput.style.display = 'block';
                    bankInput.setAttribute('required', 'required');
                    bankInput.focus();
                } else {
                    syncBankInput();
                }
            });
        }

        syncMethodUI();
    }

    function initAmountEstimator(root) {
        const amountInput = root.querySelector('[data-withdraw-amount]');
        const amountRaw = root.querySelector('[data-withdraw-amount-raw]');
        if (!amountInput || !amountRaw) {
            return;
        }

        const commissionPercent = parseFloat(amountInput.dataset.commissionPercent || '5') || 0;
        const grossEl = root.querySelector('[data-estimate-gross]');
        const feeEl = root.querySelector('[data-estimate-fee]');
        const netEl = root.querySelector('[data-estimate-net]');

        function updateEstimate() {
            const rawDigits = amountRaw.value.replace(/[^\d]/g, '');
            const gross = parseFloat(rawDigits || '0') || 0;
            const fee = gross * (commissionPercent / 100);
            const net = Math.max(0, gross - fee);

            if (grossEl) {
                grossEl.textContent = 'Rp ' + Math.round(gross).toLocaleString('id-ID');
            }
            if (feeEl) {
                feeEl.textContent = '-Rp ' + Math.round(fee).toLocaleString('id-ID');
            }
            if (netEl) {
                netEl.textContent = 'Rp ' + Math.round(net).toLocaleString('id-ID');
            }
        }

        amountInput.addEventListener('input', function () {
            const digits = amountInput.value.replace(/[^\d]/g, '');
            amountRaw.value = digits;
            amountInput.value = digits ? formatRupiah(digits) : '';
            updateEstimate();
        });

        amountInput.addEventListener('blur', function () {
            if (!amountRaw.value) {
                amountInput.value = '';
            }
        });

        root.querySelectorAll('[data-quick-amount]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const digits = String(btn.dataset.quickAmount || '').replace(/[^\d]/g, '');
                amountRaw.value = digits;
                amountInput.value = digits ? formatRupiah(digits) : '';
                updateEstimate();
            });
        });

        if (amountRaw.value) {
            amountInput.value = formatRupiah(amountRaw.value);
        }
        updateEstimate();
    }

    function initPasswordToggles(root) {
        root.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const targetId = btn.dataset.togglePassword;
                const input = targetId ? document.getElementById(targetId) : null;
                if (!input) {
                    return;
                }

                const isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.classList.toggle('fa-eye', !isHidden);
                    icon.classList.toggle('fa-eye-slash', isHidden);
                }
                btn.setAttribute('aria-label', isHidden ? 'Sembunyikan kata sandi' : 'Lihat kata sandi');
            });
        });
    }

    function initPayoutForms() {
        document.querySelectorAll('[data-payout-form]').forEach(function (form) {
            if (form.dataset.payoutInitialized === '1') {
                return;
            }
            form.dataset.payoutInitialized = '1';

            initMethodFields(form);
            initAmountEstimator(form);
            initPasswordToggles(form);
        });
    }

    document.addEventListener('DOMContentLoaded', initPayoutForms);
    document.addEventListener('turbo:load', initPayoutForms);
    initPayoutForms();
})();

