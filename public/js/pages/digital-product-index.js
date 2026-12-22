(function () {
    'use strict';

    let currentStoreFilter = 'all';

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

