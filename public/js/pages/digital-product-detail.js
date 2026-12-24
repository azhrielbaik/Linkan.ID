(function () {
    'use strict';

    function changeProductImage(thumbnailEl, src) {
        const mainImage = document.getElementById('mainDisplayImage');
        if (mainImage) mainImage.src = src;

        document.querySelectorAll('.thumbnail-gallery img').forEach(img => img.classList.remove('active'));
        if (thumbnailEl) thumbnailEl.classList.add('active');
    }

    function switchProductTab(tabId, tabEl) {
        document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));

        if (tabEl) tabEl.classList.add('active');
        const target = document.getElementById('tab-' + tabId);
        if (target) target.classList.add('active');
    }

    window.changeProductImage = changeProductImage;
    window.switchProductTab = switchProductTab;
})();

