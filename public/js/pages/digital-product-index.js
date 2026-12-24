(function () {
    'use strict';

    let currentStoreFilter = 'all';
    let pendingDeleteForm = null;

    function openStoreDeleteModal(form) {
        const modal = document.getElementById('storeDeleteConfirmModal');
        const titleEl = document.getElementById('storeDeleteConfirmTitle');
        if (!modal || !titleEl) {
            return;
        }

        const productTitle = (form.dataset.productTitle || '').trim();
        titleEl.textContent = productTitle
            ? `Apakah Anda yakin ingin menghapus produk "${productTitle}"?`
            : 'Apakah Anda yakin ingin menghapus produk ini?';

        pendingDeleteForm = form;
        modal.classList.add('active');
    }

    function closeStoreDeleteModal() {
        const modal = document.getElementById('storeDeleteConfirmModal');
        if (modal) {
            modal.classList.remove('active');
        }
        pendingDeleteForm = null;
    }

    function bindStoreDeleteModalEvents() {
        if (window.__storeDeleteModalBound) return;
        window.__storeDeleteModalBound = true;

        document.addEventListener('click', event => {
            const deleteBtn = event.target.closest('.js-delete-store-product');
            if (deleteBtn) {
                const form = deleteBtn.closest('form[data-delete-product-form]');
                if (form) {
                    event.preventDefault();
                    event.stopPropagation();
                    openStoreDeleteModal(form);
                }
                return;
            }

            if (event.target.closest('.js-close-store-delete-modal')) {
                closeStoreDeleteModal();
                return;
            }

            if (event.target.closest('.js-confirm-store-delete-modal')) {
                const formToSubmit = pendingDeleteForm;
                closeStoreDeleteModal();
                if (formToSubmit) {
                    formToSubmit.submit();
                }
                return;
            }

            const modal = document.getElementById('storeDeleteConfirmModal');
            if (modal && event.target === modal) {
                closeStoreDeleteModal();
            }
        });

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                closeStoreDeleteModal();
            }
        });
    }

    function getSearchQuery() {
        return (document.getElementById('storeSearchInput')?.value || '').toLowerCase().trim();
    }

    function matchesStoreFilter(card, normalizedQuery) {
        const title = card.querySelector('.store-card-title')?.textContent?.toLowerCase() || '';
        const matchesQuery = !normalizedQuery || title.includes(normalizedQuery);
        const status = card.dataset.stockStatus || '';
        const micrositeCount = parseInt(card.dataset.micrositeCount || '0', 10);

        const matchesCategory = currentStoreFilter === 'all'
            || (currentStoreFilter === 'unattached' && micrositeCount === 0)
            || status === currentStoreFilter;

        return matchesQuery && matchesCategory;
    }

    function filterStoreProducts(query) {
        const normalizedQuery = (query ?? getSearchQuery()).toLowerCase().trim();
        document.querySelectorAll('.store-product-grid .store-product-card').forEach(card => {
            card.style.display = matchesStoreFilter(card, normalizedQuery) ? '' : 'none';
        });
    }

    function setStoreFilter(filter, activeBtn) {
        currentStoreFilter = filter;
        document.querySelectorAll('.store-filter-chip').forEach(chip => chip.classList.remove('is-active'));
        if (activeBtn) activeBtn.classList.add('is-active');
        filterStoreProducts(getSearchQuery());
    }

    function bindStoreIndexEvents() {
        bindStoreDeleteModalEvents();

        const searchInput = document.getElementById('storeSearchInput');
        if (searchInput && !searchInput.dataset.storeBound) {
            searchInput.dataset.storeBound = 'true';
            searchInput.addEventListener('input', event => filterStoreProducts(event.target.value));
        }

        document.querySelectorAll('.store-filter-chip').forEach(chip => {
            if (chip.dataset.storeBound) return;
            chip.dataset.storeBound = 'true';
            chip.addEventListener('click', () => setStoreFilter(chip.dataset.storeFilter || 'all', chip));
        });

        document.querySelectorAll('.store-product-card[data-detail-url]').forEach(card => {
            if (card.dataset.storeBound) return;
            card.dataset.storeBound = 'true';
            card.addEventListener('click', event => {
                if (event.target.closest('a, button, form, .store-card-meta-row')) return;
                window.location.href = card.dataset.detailUrl;
            });
        });
    }

    window.setStoreFilter = setStoreFilter;
    window.filterStoreProducts = filterStoreProducts;

    window.addEventListener('stock:updated', () => filterStoreProducts(getSearchQuery()));
    document.addEventListener('DOMContentLoaded', bindStoreIndexEvents);
    document.addEventListener('turbo:load', bindStoreIndexEvents);
})();

