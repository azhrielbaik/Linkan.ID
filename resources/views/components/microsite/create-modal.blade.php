<div class="new-microsite-modal-overlay" id="newMicrositeModalOverlay">
    <div class="new-microsite-modal-wrapper">
        
        <!-- FLOATING DETACHED CLOSE BUTTON -->
        <button type="button" class="floating-close-btn" onclick="closeNewMicrositeModal()" title="{{ __('microsite.close_modal') }}">&times;</button>

        <div class="new-microsite-modal-card">
            
            <!-- MODAL HEADER & STEP DOTS -->
            <div class="new-microsite-modal-header">
                <div>
                    <h3 class="new-microsite-modal-title" id="wizardTitle">
                        <i class="fas fa-brush" class="upload-text-highlight"></i> {{ __('admin.create_new_microsite') }}
                    </h3>
                    <p class="new-microsite-modal-subtitle" id="wizardSubtitle">
                        {{ __('microsite.create_step_1_title') }}
                    </p>
                </div>
                
                <div class="wizard-header-right">
                    <!-- STEP DOTS INDICATOR -->
                    <div class="wizard-step-dots">
                        <span class="step-dot active" id="dotStep1" onclick="goToStep(1)" title="{{ __('microsite.create_step_1') }}"></span>
                        <span class="step-dot" id="dotStep2" onclick="goToStep(2)" title="{{ __('microsite.create_step_2') }}"></span>
                    </div>
                </div>
            </div>

            <form action="{{ route('admin.microsites.store', [], false) }}" method="POST" id="newMicrositeForm" data-turbo="false" data-check-alias-url="{{ route('admin.microsites.check-alias', [], false) }}" data-has-validation-errors="{{ ($errors->has('alias') || $errors->has('title') || $errors->has('purpose') || $errors->has('bio')) ? '1' : '0' }}" data-alias-error="{{ $errors->first('alias') }}">
                @csrf
                <input type="hidden" name="purpose" id="selectedPurpose" value="{{ old('purpose', '') }}">

                <!-- STEP 1: PURPOSE SELECTION (SINGLE PAGE VIEW) -->
                <div class="wizard-step-content active" id="wizardStep1">
                    <div class="purpose-vertical-list">
                        
                        <!-- Card 1: Portofolio -->
                        <div class="image-style-option-card" onclick="selectPurposeCard('portofolio', this)">
                            <div class="option-thumb-box">
                                <div class="option-mobile-icon-badge" class="wizard-card-portfolio-bg">
                                    <i class="fas fa-user-tie" class="wizard-card-portfolio-icon"></i>
                                </div>
                                <div class="thumb-ui-mockup portfolio-mockup">
                                    <div class="mock-avatar-circle">
                                        <i class="fas fa-user-tie" class="wizard-card-portfolio-icon-sm"></i>
                                    </div>
                                    <div class="mock-lines">
                                        <div class="mock-line-title"></div>
                                        <div class="mock-line-sub"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="option-text-info">
                                <span class="option-main-title">{{ __('admin.purpose_portfolio') }}</span>
                                <span class="option-sub-desc">{{ __('admin.purpose_portfolio_desc') }}</span>
                            </div>
                            <i class="fas fa-chevron-right option-chevron-arrow"></i>
                        </div>

                        <!-- Card 2: Jualan Produk / Marketing -->
                        <div class="image-style-option-card" onclick="selectPurposeCard('marketing', this)">
                            <div class="option-thumb-box">
                                <div class="option-mobile-icon-badge" class="wizard-card-marketing-bg">
                                    <i class="fas fa-store" class="wizard-card-marketing-icon"></i>
                                </div>
                                <div class="thumb-ui-mockup store-mockup">
                                    <div class="mock-store-card">
                                        <div class="mock-store-icon">
                                            <i class="fas fa-shopping-bag" class="wizard-card-marketing-icon-sm"></i>
                                        </div>
                                        <div class="mock-store-badge">STORE</div>
                                    </div>
                                </div>
                            </div>
                            <div class="option-text-info">
                                <span class="option-main-title">{{ __('admin.purpose_marketing') }}</span>
                                <span class="option-sub-desc">{{ __('admin.purpose_marketing_desc') }}</span>
                            </div>
                            <i class="fas fa-chevron-right option-chevron-arrow"></i>
                        </div>

                        <!-- Card 3: Affiliate -->
                        <div class="image-style-option-card" onclick="selectPurposeCard('affiliate', this)">
                            <div class="option-thumb-box">
                                <div class="option-mobile-icon-badge wizard-card-affiliate-bg">
                                    <i class="fas fa-link wizard-card-affiliate-icon"></i>
                                </div>
                                <div class="thumb-ui-mockup affiliate-mockup">
                                    <div class="mock-link-pill">
                                        <i class="fas fa-link wizard-card-affiliate-icon-sm"></i>
                                        <span>affiliate.link</span>
                                    </div>
                                    <div class="mock-link-pill sub">
                                        <i class="fas fa-share-alt wizard-card-affiliate-icon-sm-blue"></i>
                                        <span>ref=linkan</span>
                                    </div>
                                </div>
                            </div>
                            <div class="option-text-info">
                                <span class="option-main-title">{{ __('admin.purpose_affiliate') }}</span>
                                <span class="option-sub-desc">{{ __('admin.purpose_affiliate_desc') }}</span>
                            </div>
                            <i class="fas fa-chevron-right option-chevron-arrow"></i>
                        </div>

                        <!-- Card 4: Lainnya -->
                        <div class="image-style-option-card" onclick="selectPurposeCard('lainnya', this)">
                            <div class="option-thumb-box">
                                <div class="option-mobile-icon-badge" class="wizard-card-other-bg">
                                    <i class="fas fa-layer-group" class="wizard-card-other-icon"></i>
                                </div>
                                <div class="thumb-ui-mockup custom-mockup">
                                    <div class="mock-layer-box top"></div>
                                    <div class="mock-layer-box mid"></div>
                                    <div class="mock-layer-box bot"></div>
                                </div>
                            </div>
                            <div class="option-text-info">
                                <span class="option-main-title">{{ __('admin.purpose_other') }}</span>
                                <span class="option-sub-desc">{{ __('admin.purpose_other_desc') }}</span>
                            </div>
                            <i class="fas fa-chevron-right option-chevron-arrow"></i>
                        </div>

                    </div>

                    <div class="wizard-modal-footer">
                        <button type="button" class="btn-action-secondary" onclick="closeNewMicrositeModal()">
                            {{ __('admin.cancel') }}
                        </button>
                        <button type="button" class="btn-action-primary" id="btnNextStep1" onclick="goToStep(2)" disabled>
                            Lanjut <i class="fas fa-arrow-right" class="wizard-icon-secondary"></i>
                        </button>
                    </div>
                </div>

                <!-- STEP 2: MICROSITE DETAILS (SINGLE PAGE VIEW) -->
                <div class="wizard-step-content" id="wizardStep2" style="display: none;">
                    <div class="step-fields-container">
                        
                        <div class="form-field-item card-title-row">
                            <label class="field-label">{{ __('admin.microsite_title_label') }} <span class="required-asterisk">*</span></label>
                            <input type="text" name="title" id="micrositeNameInput" class="form-control-input" placeholder="{{ __('admin.microsite_title_placeholder') }}" value="{{ old('title', Auth::user()->name) }}" required>
                        </div>

                        <div class="form-field-item form-field-margin">
                            <label class="field-label">{{ __('microsite.microsite_address') }} <span class="required-asterisk">*</span></label>
                            <div style="display: flex; align-items: stretch; width: 100%;">
                                <span style="background-color: #f3f4f6; border: 1px solid #d1d5db; border-right: none; border-top-left-radius: 0.375rem; border-bottom-left-radius: 0.375rem; padding: 0.5rem 0.75rem; color: #4b5563; font-size: 0.875rem; white-space: nowrap; display: flex; align-items: center;">linkan.id/</span>
                                <input type="text" name="alias" id="micrositeAliasInput" class="form-control-input" style="border-top-left-radius: 0; border-bottom-left-radius: 0; flex: 1;" placeholder="alamat-anda" maxlength="12" value="{{ old('alias', '') }}" autocomplete="off" required>
                            </div>
                            <div id="micrositeAliasStatus" role="status" aria-live="polite" style="font-size: 0.78rem; margin-top: 6px; font-weight: 500; display: {{ $errors->has('alias') ? 'block' : 'none' }}; color: {{ $errors->has('alias') ? '#dc2626' : '#6b7280' }};">
                                @error('alias'){{ $message }}@enderror
                            </div>
                            <small style="color: #6b7280; font-size: 0.75rem; margin-top: 4px; display: block;">{{ __('microsite.address_helper') }}</small>
                        </div>

                        <div class="form-field-item form-field-margin">
                            <label class="field-label">{{ __('admin.microsite_bio_label') }}</label>
                            <textarea name="bio" class="form-control-input" rows="3" placeholder="{{ __('admin.microsite_bio_placeholder') }}">{{ old('bio') }}</textarea>
                        </div>

                    </div>

                    <div class="wizard-modal-footer">
                        <button type="button" class="btn-action-secondary" onclick="goToStep(1)">
                            <i class="fas fa-arrow-left" class="wizard-icon-back"></i> Kembali
                        </button>
                        <button type="submit" class="btn-action-primary" id="btnSubmitNewMicrosite">
                            <i class="fas fa-brush" class="wizard-icon-back"></i> {{ __('admin.create_microsite_btn') }}
                        </button>
                    </div>
                </div>

            </form>
        </div>
    </div>
</div>

<script>
(function () {
    function initCreateMicrositeAliasCheck() {
        const form = document.getElementById('newMicrositeForm');
        const nameInput = document.getElementById('micrositeNameInput');
        const aliasInput = document.getElementById('micrositeAliasInput');
        const aliasStatus = document.getElementById('micrositeAliasStatus');
        const submitBtn = document.getElementById('btnSubmitNewMicrosite');
        const checkAliasUrl = form ? form.dataset.checkAliasUrl : '';

        if (!form || !aliasInput || !aliasStatus || !submitBtn) return;
        if (form.dataset.aliasCheckBound === '1') return;
        form.dataset.aliasCheckBound = '1';

        let isManuallyEdited = aliasInput.value.trim().length > 0;
        let aliasAvailable = false;
        let lastCheckedAlias = '';
        let requestSeq = 0;
        let debounceTimer = null;
        let activeController = null;

        function slugifyAlias(raw) {
            return String(raw || '')
                .toLowerCase()
                .replace(/[^a-z0-9-]/g, '-')
                .replace(/-+/g, '-')
                .substring(0, 12);
        }

        function setAliasFeedback(state, message) {
            aliasStatus.style.display = message ? 'block' : 'none';
            aliasStatus.textContent = message || '';

            if (state === 'available') {
                aliasStatus.style.color = '#059669';
                aliasInput.style.borderColor = '#10b981';
                submitBtn.disabled = false;
            } else if (state === 'unavailable') {
                aliasStatus.style.color = '#dc2626';
                aliasInput.style.borderColor = '#ef4444';
                submitBtn.disabled = true;
            } else if (state === 'checking') {
                aliasStatus.style.color = '#64748b';
                aliasInput.style.borderColor = '#cbd5e1';
                submitBtn.disabled = true;
            } else {
                aliasInput.style.borderColor = '';
                submitBtn.disabled = true;
            }
        }

        function resetAliasCheckState() {
            clearTimeout(debounceTimer);
            if (activeController) {
                activeController.abort();
                activeController = null;
            }
            requestSeq++;
            isManuallyEdited = false;
            aliasAvailable = false;
            lastCheckedAlias = '';
            aliasInput.value = '';
            setAliasFeedback('idle', '');
        }

        window.resetMicrositeAliasCheck = resetAliasCheckState;

        async function verifyAliasAvailability(force = false) {
            const alias = aliasInput.value.trim().toLowerCase();

            if (!alias) {
                requestSeq++;
                if (activeController) {
                    activeController.abort();
                    activeController = null;
                }
                aliasAvailable = false;
                lastCheckedAlias = '';
                setAliasFeedback('idle', '');
                return false;
            }

            if (!force && alias === lastCheckedAlias && !activeController) {
                return aliasAvailable;
            }

            if (activeController) {
                activeController.abort();
            }
            const controller = new AbortController();
            activeController = controller;
            const seq = ++requestSeq;

            setAliasFeedback('checking', 'Memeriksa ketersediaan alamat microsite...');

            try {
                const url = `${checkAliasUrl}?alias=${encodeURIComponent(alias)}`;
                const response = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller.signal
                });

                if (seq !== requestSeq) return false;

                if (!response.ok) {
                    aliasAvailable = false;
                    lastCheckedAlias = '';
                    setAliasFeedback('unavailable', 'Gagal memeriksa ketersediaan alamat. Silakan coba lagi.');
                    return false;
                }

                const data = await response.json();
                if (seq !== requestSeq) return false;

                lastCheckedAlias = alias;
                aliasAvailable = Boolean(data.available);
                setAliasFeedback(aliasAvailable ? 'available' : 'unavailable', data.message || '');
                return aliasAvailable;
            } catch (err) {
                if (err.name === 'AbortError' || seq !== requestSeq) return false;
                aliasAvailable = false;
                lastCheckedAlias = '';
                setAliasFeedback('unavailable', 'Gagal memeriksa ketersediaan alamat. Periksa koneksi Anda.');
                return false;
            } finally {
                if (seq === requestSeq) {
                    activeController = null;
                }
            }
        }

        function scheduleAliasCheck() {
            aliasAvailable = false;
            lastCheckedAlias = '';
            clearTimeout(debounceTimer);
            if (!aliasInput.value.trim()) {
                if (activeController) {
                    activeController.abort();
                    activeController = null;
                }
                requestSeq++;
                setAliasFeedback('idle', '');
                return;
            }
            setAliasFeedback('checking', 'Memeriksa ketersediaan alamat microsite...');
            debounceTimer = setTimeout(() => verifyAliasAvailability(false), 300);
        }

        aliasInput.addEventListener('input', function () {
            isManuallyEdited = true;
            this.value = slugifyAlias(this.value);
            scheduleAliasCheck();
        });

        aliasInput.addEventListener('focus', function () {
            const alias = this.value.trim().toLowerCase();
            if (alias && alias !== lastCheckedAlias && !activeController) {
                verifyAliasAvailability(true);
            }
        });

        if (nameInput) {
            nameInput.addEventListener('input', function () {
                if (!isManuallyEdited) {
                    aliasInput.value = slugifyAlias(this.value).replace(/^-|-$/g, '');
                    scheduleAliasCheck();
                }
            });
        }

        function handleEnterStep2() {
            if (!aliasInput.value.trim() && nameInput && nameInput.value.trim()) {
                aliasInput.value = slugifyAlias(nameInput.value).replace(/^-|-$/g, '');
            }
            if (aliasInput.value.trim()) {
                verifyAliasAvailability(true);
            } else {
                setAliasFeedback('idle', '');
            }
        }

        const btnNextStep1 = document.getElementById('btnNextStep1');
        const dotStep2 = document.getElementById('dotStep2');
        if (btnNextStep1) btnNextStep1.addEventListener('click', handleEnterStep2);
        if (dotStep2) dotStep2.addEventListener('click', handleEnterStep2);

        // Awal: disable tombol submit sampai alamat terbukti tersedia
        if (!aliasInput.value.trim()) {
            setAliasFeedback('idle', '');
        }

        form.addEventListener('submit', async function (event) {
            const alias = aliasInput.value.trim().toLowerCase();
            if (!alias) {
                event.preventDefault();
                setAliasFeedback('unavailable', 'Alamat microsite wajib diisi.');
                aliasInput.focus();
                return;
            }

            if (!aliasAvailable || alias !== lastCheckedAlias || activeController) {
                event.preventDefault();
                const ok = await verifyAliasAvailability(true);
                if (ok) {
                    form.submit();
                } else {
                    aliasInput.focus();
                }
            }
        });

        if (form.dataset.hasValidationErrors === '1') {
            const modalOverlay = document.getElementById('newMicrositeModalOverlay');
            if (modalOverlay) {
                modalOverlay.classList.add('active');
                document.body.style.overflow = 'hidden';
                if (typeof window.goToStep === 'function') {
                    window.goToStep(2);
                }
            }
            const initialAliasError = form.dataset.aliasError || '';
            if (initialAliasError) {
                setAliasFeedback('unavailable', initialAliasError);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCreateMicrositeAliasCheck);
    } else {
        initCreateMicrositeAliasCheck();
    }

    document.addEventListener('turbo:load', initCreateMicrositeAliasCheck);
})();
</script>
