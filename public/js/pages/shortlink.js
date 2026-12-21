function toggleSection(mode) {
    const viewSec = document.getElementById('panel-view-section');
    const editSec = document.getElementById('panel-edit-section');
    const pwdSec = document.getElementById('panel-password-section');
    const expSec = document.getElementById('panel-expires-section');

    if(viewSec) viewSec.style.display = (mode === 'view') ? 'block' : 'none';
    if(editSec) editSec.style.display = (mode === 'edit') ? 'block' : 'none';
    if(pwdSec) pwdSec.style.display = (mode === 'password') ? 'block' : 'none';
    if(expSec) expSec.style.display = (mode === 'expires') ? 'block' : 'none';
}

function copyToClipboard() {
    const input = document.getElementById("shortlinkInput");
    if(input) {
        input.select();
        input.setSelectionRange(0, 99999);
        document.execCommand("copy");
        
        const copyBtn = document.querySelector('.btn-copy');
        const originalHTML = copyBtn.innerHTML;
        copyBtn.innerHTML = '<i class="fas fa-check"></i> ' + window.ShortlinkConfig.translations.copied;
        setTimeout(() => {
            copyBtn.innerHTML = originalHTML;
        }, 2000);
    }
}

function closeToast() {
    const toast = document.getElementById('successToast');
    if (toast) {
        toast.classList.add('hiding');
        setTimeout(() => {
            toast.remove();
        }, 400); // Wait for animation to finish
    }
}

function generateRandomSlug() {
    const length = 6;
    const characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    let result = '';
    for (let i = 0; i < length; i++) {
        result += characters.charAt(Math.floor(Math.random() * characters.length));
    }
    
    const slugInput = document.getElementById('slug');
    if(slugInput) {
        slugInput.value = result;
        slugInput.style.backgroundColor = '#FFF3E6';
        slugInput.style.color = '#FF9040';
        setTimeout(() => {
            slugInput.style.backgroundColor = 'transparent';
            slugInput.style.color = 'inherit';
        }, 300);
    }
}

function showCopiedState(btn) {
    const originalHtml = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-check"></i>';
    btn.style.background = '#2ecc40';
    btn.style.color = '#fff';
    setTimeout(() => {
        btn.innerHTML = originalHtml;
        btn.style.background = '';
        btn.style.color = '';
    }, 2000);
}

function copySlugToClipboard(text, btn) {
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(() => {
            showCopiedState(btn);
        }).catch(err => {
            console.error('Failed to copy: ', err);
            fallbackCopy(text, btn);
        });
    } else {
        fallbackCopy(text, btn);
    }
}

function fallbackCopy(text, btn) {
    const textArea = document.createElement("textarea");
    textArea.value = text;
    textArea.style.position = "fixed";
    textArea.style.left = "-999999px";
    textArea.style.top = "-999999px";
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    try {
        const successful = document.execCommand('copy');
        if (successful) showCopiedState(btn);
    } catch (err) {
        console.error('Fallback copy failed', err);
    }
    document.body.removeChild(textArea);
}

// Detail Panel Logic
if (!window.shortlinkEventDelegationSet) {
    window.shortlinkEventDelegationSet = true;

    window.openPanel = function() {
        const currentOverlay = document.getElementById('sl-overlay');
        const currentPanel = document.getElementById('sl-panel');
        if(currentOverlay) currentOverlay.classList.add('is-visible');
        if(currentPanel) currentPanel.classList.add('is-open');
    }

    window.closePanel = function() {
        const viewSec = document.getElementById('panel-view-section');
        if (viewSec && viewSec.style.display === 'none') {
            toggleSection('view');
            return;
        }
        
        const currentOverlay = document.getElementById('sl-overlay');
        const currentPanel = document.getElementById('sl-panel');
        if(currentOverlay) currentOverlay.classList.remove('is-visible');
        if(currentPanel) currentPanel.classList.remove('is-open');
    }

    document.addEventListener('click', function(e) {
        // Close Panel
        if (e.target.closest('#sl-panel-close') || e.target.id === 'sl-overlay') {
            closePanel();
        }

        // Detail button
        const btn = e.target.closest('.sl-btn--detail');
        if (btn) {
            e.preventDefault();
            const card = btn.closest('.sl-card');
            if (!card) return;

            const form = document.getElementById('panel-form');
            if(form) {
                const template = form.dataset.updateUrlTemplate;
                const encodedId = encodeURIComponent(card.dataset.id);
                form.action = template
                    ? template.replace('__ID__', encodedId)
                    : window.ShortlinkConfig.routes.updateBase + '/' + encodedId;
            }

            const panelInputSlug = document.getElementById('panel-input-slug');
            if(panelInputSlug) panelInputSlug.value = card.dataset.slug;

            const panelInputTitle = document.getElementById('panel-input-title');
            if(panelInputTitle) panelInputTitle.value = card.dataset.title;

            const hasPassword = card.dataset.hasPassword === '1';

            const panelInputPassword = document.getElementById('panel-input-password');
            if(panelInputPassword) panelInputPassword.value = '';

            const removePasswordCheckbox = document.getElementById('panel-remove-password');
            if(removePasswordCheckbox) removePasswordCheckbox.checked = false;

            const removePasswordWrap = document.getElementById('panel-remove-password-wrap');
            if(removePasswordWrap) removePasswordWrap.style.display = hasPassword ? 'block' : 'none';

            const passwordHint = document.getElementById('panel-password-hint');
            if(passwordHint) {
                passwordHint.innerText = hasPassword
                    ? 'Kata sandi sedang aktif. Kosongkan jika tidak ingin mengubah, atau centang hapus di bawah.'
                    : 'Masukkan kata sandi untuk mengunci tautan ini.';
            }

            const panelInputExpires = document.getElementById('panel-input-expires');
            if(panelInputExpires) panelInputExpires.value = card.dataset.expires;

            toggleSection('view');

            const panelTitle = document.getElementById('panel-title');
            if(panelTitle) panelTitle.innerText = card.dataset.title;
            
            const urlEl = document.getElementById('panel-url');
            if(urlEl) urlEl.href = card.dataset.url;

            const panelCreatedDate = document.getElementById('panel-created-date');
            if(panelCreatedDate) panelCreatedDate.innerText = card.dataset.created;

            const statusPasswordIcon = document.getElementById('status-password-icon');
            const statusPassword = document.getElementById('status-password');
            if(statusPassword) {
                if (hasPassword) {
                    statusPassword.innerText = window.ShortlinkConfig.translations.password_protected;
                    if (statusPasswordIcon) statusPasswordIcon.className = 'fas fa-lock';
                } else {
                    statusPassword.innerText = window.ShortlinkConfig.translations.pub_link;
                    if (statusPasswordIcon) statusPasswordIcon.className = 'fas fa-unlock';
                }
            }

            const statusExpires = document.getElementById('status-expires');
            if(statusExpires) {
                if (card.dataset.expires) {
                    statusExpires.innerText = window.ShortlinkConfig.translations.expired_label + ': ' + card.dataset.expires.replace('T', ' ');
                } else {
                    statusExpires.innerText = window.ShortlinkConfig.translations.no_time_limit;
                }
            }

            const panelSlug = document.getElementById('panel-slug-badge');
            if(panelSlug) {
                const urlPath = new URL(card.dataset.url).pathname;
                panelSlug.innerText = urlPath;
            }
            
            const panelDesc = document.getElementById('panel-desc');
            if(panelDesc) panelDesc.innerText = card.dataset.description || window.ShortlinkConfig.translations.desc_placeholder;
            
            const destEl = document.getElementById('panel-destination');
            if(destEl) {
                destEl.href = card.dataset.destination;
                destEl.innerText = card.dataset.destination;
            }

            const urlEl2 = document.getElementById('panel-url');
            if(urlEl2) {
                urlEl2.href = card.dataset.url;
                urlEl2.innerText = card.dataset.url;
            }

            const panelCreated = document.getElementById('panel-created');
            if(panelCreated) panelCreated.innerText = card.dataset.created;
            
            const panelUpdated = document.getElementById('panel-updated');
            if(panelUpdated) panelUpdated.innerText = card.dataset.updated;

            openPanel();
            const btnAnalytics = document.getElementById('panel-btn-analytics');
            if(btnAnalytics) {
                const analyticsLink = card.querySelector('a[title="Analytics"]');
                if(analyticsLink) btnAnalytics.href = analyticsLink.href;
            }
        }

        // Segmented tab
        const tab = e.target.closest('.segment-tab');
        if (tab) {
            e.preventDefault();
            const sortVal = tab.dataset.sort;
            const sortSelect = document.querySelector('select[name="sort"]');
            if (sortSelect) {
                sortSelect.value = sortVal;
                tab.parentElement.querySelectorAll('.segment-tab').forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                window.performAjaxSearch();
            }
        }

        // Edit direct
        const editBtn = e.target.closest('.sl-btn--edit-direct');
        if (editBtn) {
            e.preventDefault();
            const card = editBtn.closest('.sl-card');
            if (card) {
                const detailBtn = card.querySelector('.sl-btn--detail');
                if (detailBtn) {
                    detailBtn.click();
                    setTimeout(() => {
                        toggleSection('edit');
                    }, 50);
                }
            }
        }

        // Clear search
        const clearLink = e.target.closest('.fa-times-circle')?.parentElement || e.target.closest('input[name="search"] ~ a');
        if (clearLink && clearLink.closest('div[style*="position: relative"]')) {
            e.preventDefault();
            const searchInput = document.querySelector('input[name="search"]');
            if (searchInput) searchInput.value = '';
            window.performAjaxSearch();
        }

        // Pagination
        const pageLink = e.target.closest('.pagination a, .pagination-container a, [style*="margin-top: 20px"] a');
        if (pageLink && pageLink.href) {
            const isShortlinkPagination = pageLink.closest('[style*="margin-top: 20px"]');
            if (isShortlinkPagination) {
                e.preventDefault();
                window.fetchAndUpdate(pageLink.href);
            }
        }
    });
}

// Attach submit event listener on turbo:load because the form element changes every load
document.addEventListener("turbo:load", function() {
    window.toggleMobileForm = function() {
        const formCol = document.querySelector('.mobile-form-collapse');
        if (formCol) {
            formCol.classList.toggle('is-open');
            if (formCol.classList.contains('is-open')) {
                formCol.scrollIntoView({ behavior: 'smooth' });
            }
        }
    };

    const searchInput = document.querySelector('input[name="search"]');
    const sortSelect = document.querySelector('select[name="sort"]');
    const searchForm = document.getElementById('search-filter-form');
    let debounceTimeout;

    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            e.preventDefault();
            window.performAjaxSearch();
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(debounceTimeout);
            debounceTimeout = setTimeout(() => {
                window.performAjaxSearch();
            }, 300);
        });
    }

    window.performAjaxSearch = function() {
        const currentSearchInput = document.querySelector('input[name="search"]');
        const currentSortSelect = document.querySelector('select[name="sort"]');
        const searchVal = currentSearchInput ? currentSearchInput.value : '';
        const sortVal = currentSortSelect ? currentSortSelect.value : 'newest';
        
        const url = new URL(window.location.origin + window.location.pathname);
        if (searchVal.trim() !== '') {
            url.searchParams.set('search', searchVal);
        }
        if (sortVal !== 'newest') {
            url.searchParams.set('sort', sortVal);
        }
        
        window.fetchAndUpdate(url.toString());
    }

    window.fetchAndUpdate = function(url) {
        const listContainer = document.querySelector('.engagement-list');
        if (listContainer) listContainer.style.opacity = '0.5';

        fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(res => res.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            const newList = doc.querySelector('.engagement-list');
            const currentList = document.querySelector('.engagement-list');
            if (newList && currentList) {
                currentList.innerHTML = newList.innerHTML;
                currentList.style.opacity = '1';
            }

            const newPagination = doc.querySelector('[style*="margin-top: 20px"]');
            const currentPagination = document.querySelector('[style*="margin-top: 20px"]');
            if (newPagination && currentPagination) {
                currentPagination.innerHTML = newPagination.innerHTML;
            } else if (currentPagination) {
                currentPagination.innerHTML = '';
            }

            const newResultsText = doc.querySelector('.card-header div[style*="font-size: 13px"]');
            const currentResultsText = document.querySelector('.card-header div[style*="font-size: 13px"]');
            if (newResultsText && currentResultsText) {
                currentResultsText.innerHTML = newResultsText.innerHTML;
            }

            const newTotalLinksBox = doc.querySelector('.stat-box:nth-child(2) strong');
            const currentTotalLinksBox = document.querySelector('.stat-box:nth-child(2) strong');
            if (newTotalLinksBox && currentTotalLinksBox) {
                currentTotalLinksBox.innerHTML = newTotalLinksBox.innerHTML;
            }

            const newSearchWrapper = doc.querySelector('input[name="search"]').parentElement;
            const currentSearchWrapper = document.querySelector('input[name="search"]').parentElement;
            if (newSearchWrapper && currentSearchWrapper) {
                const clearBtn = currentSearchWrapper.querySelector('a');
                const newClearBtn = newSearchWrapper.querySelector('a');
                if (clearBtn && !newClearBtn) {
                    clearBtn.remove();
                } else if (!clearBtn && newClearBtn) {
                    currentSearchWrapper.appendChild(newClearBtn);
                }
            }

            const currentSortSelect2 = document.querySelector('select[name="sort"]');
            if (currentSortSelect2) {
                const currentSort = currentSortSelect2.value || 'newest';
                document.querySelectorAll('.segment-tab').forEach(t => {
                    if (t.dataset.sort === currentSort) {
                        t.classList.add('active');
                    } else {
                        t.classList.remove('active');
                    }
                });
            }

            history.pushState(null, '', url);
        })
        .catch(err => {
            console.error('Ajax search failed:', err);
            if (listContainer) listContainer.style.opacity = '1';
        });
    }
});
