(function () {
    'use strict';

    const SEVERITY_CLASSES = ['is-info', 'is-success', 'is-warning', 'is-danger'];

    function applySeverityClass(element, severity) {
        if (!element) return;
        SEVERITY_CLASSES.forEach(cls => element.classList.remove(cls));
        const safeClass = SEVERITY_CLASSES.includes('is-' + severity) ? 'is-' + severity : 'is-info';
        element.classList.add(safeClass);
    }

    function openNoticeModal(notice) {
        const dialog = document.getElementById('platformNoticeModal');
        if (!dialog || !notice) return;

        const severity = notice.severity || 'info';
        const iconWrap = document.getElementById('platformNoticeModalIcon');
        const badgeEl = document.getElementById('platformNoticeModalBadge');
        const titleEl = document.getElementById('platformNoticeModalTitle');
        const metaEl = document.getElementById('platformNoticeModalMeta');
        const messageEl = document.getElementById('platformNoticeModalMessage');
        const timeEl = document.getElementById('platformNoticeModalTime');
        const actionEl = document.getElementById('platformNoticeModalAction');

        applySeverityClass(iconWrap, severity);
        applySeverityClass(badgeEl, severity);

        if (iconWrap) {
            const icon = document.createElement('i');
            icon.className = notice.icon || 'fas fa-circle-info';
            iconWrap.replaceChildren(icon);
        }
        if (badgeEl) badgeEl.textContent = notice.category || 'Pengumuman';
        if (titleEl) titleEl.textContent = notice.title || 'Detail Pemberitahuan';
        if (messageEl) messageEl.textContent = notice.full_message || notice.summary || '';
        if (timeEl) timeEl.textContent = notice.time_ago ? 'Diterima: ' + notice.time_ago : '';

        if (metaEl) {
            metaEl.textContent = notice.meta || '';
            metaEl.hidden = !notice.meta;
        }

        if (actionEl) {
            if (notice.action_url && notice.action_label) {
                actionEl.href = notice.action_url;
                actionEl.textContent = notice.action_label;
                actionEl.hidden = false;
            } else {
                actionEl.hidden = true;
            }
        }

        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
        } else {
            dialog.setAttribute('open', 'open');
        }
    }

    function closeNoticeModal() {
        const dialog = document.getElementById('platformNoticeModal');
        if (!dialog) return;

        if (typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    function bindPlatformNoticesEvents() {
        if (window.__platformNoticesBound) return;
        window.__platformNoticesBound = true;

        document.addEventListener('click', function (event) {
            const card = event.target.closest('[data-notice-card="1"]');
            if (card) {
                event.preventDefault();
                try {
                    const notice = JSON.parse(card.dataset.noticePayload || '{}');
                    openNoticeModal(notice);
                } catch (err) {
                    console.error('Gagal membaca detail pemberitahuan:', err);
                }
                return;
            }

            if (event.target.closest('[data-close-notice-modal="1"]')) {
                event.preventDefault();
                closeNoticeModal();
                return;
            }

            const dialog = document.getElementById('platformNoticeModal');
            if (dialog && dialog.open && event.target === dialog) {
                closeNoticeModal();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', bindPlatformNoticesEvents);
    document.addEventListener('turbo:load', bindPlatformNoticesEvents);
    if (document.readyState !== 'loading') {
        bindPlatformNoticesEvents();
    }
})();

