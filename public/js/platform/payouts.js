// Platform Admin Payouts Management Scripts

function getPayoutsBaseUrl() {
    const config = window.PlatformPayoutsConfig || {};
    return (config.payoutsBaseUrl || '/platform-admin/payouts').replace(/\/+$/, '');
}

function showModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function hideModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove('show');
    document.body.style.overflow = 'auto';
}

function showRejectModal(id, sellerName, amount) {
    const form = document.getElementById('rejectPayoutForm');
    if (form) form.action = `${getPayoutsBaseUrl()}/${id}/reject`;

    const nameElem = document.getElementById('modalSellerName');
    const amountElem = document.getElementById('modalPayoutAmount');
    if (nameElem) nameElem.textContent = sellerName;
    if (amountElem) amountElem.textContent = amount;
    showModal('rejectPayoutModal');
}

function closeRejectModal() {
    hideModal('rejectPayoutModal');
}

function showHoldModal(id, sellerName, amount) {
    const form = document.getElementById('holdPayoutForm');
    if (form) form.action = `${getPayoutsBaseUrl()}/${id}/hold`;

    const nameElem = document.getElementById('holdModalSellerName');
    const amountElem = document.getElementById('holdModalPayoutAmount');
    const notesElem = document.getElementById('hold_admin_notes');
    if (nameElem) nameElem.textContent = sellerName;
    if (amountElem) amountElem.textContent = amount;
    if (notesElem) notesElem.value = '';
    showModal('holdPayoutModal');
}

function closeHoldModal() {
    hideModal('holdPayoutModal');
}

function showCompleteModal(id, sellerName, amount, bank, accountNumber, accountName) {
    const form = document.getElementById('completePayoutForm');
    if (form) {
        form.reset();
        form.action = `${getPayoutsBaseUrl()}/${id}/complete`;
    }

    const nameElem = document.getElementById('completeModalSellerName');
    const amountElem = document.getElementById('completeModalPayoutAmount');
    const destElem = document.getElementById('completeModalDestination');
    if (nameElem) nameElem.textContent = sellerName;
    if (amountElem) amountElem.textContent = amount;
    if (destElem) destElem.textContent = `${bank} - ${accountNumber} (a.n ${accountName})`;
    showModal('completePayoutModal');
}

function closeCompleteModal() {
    hideModal('completePayoutModal');
}

function showReasonModal(reason, processedAt) {
    const reasonElem = document.getElementById('reasonContent');
    const dateElem = document.getElementById('reasonProcessedAt');
    if (reasonElem) reasonElem.textContent = reason;
    if (dateElem) dateElem.textContent = processedAt;
    showModal('reasonDetailModal');
}

function closeReasonModal() {
    hideModal('reasonDetailModal');
}

function showApproveModal(id, sellerName, amount, bank, accountNumber, accountName) {
    const form = document.getElementById('approvePayoutForm');
    if (form) form.action = `${getPayoutsBaseUrl()}/${id}/approve`;

    const nameElem = document.getElementById('approveModalSellerName');
    const amountElem = document.getElementById('approveModalPayoutAmount');
    const destElem = document.getElementById('approveModalDestination');
    const pwdInput = document.getElementById('approve_admin_password');
    if (nameElem) nameElem.textContent = sellerName;
    if (amountElem) amountElem.textContent = amount;
    if (destElem) destElem.textContent = `${bank} - ${accountNumber} (a.n ${accountName})`;
    if (pwdInput) {
        pwdInput.value = '';
        setTimeout(() => pwdInput.focus(), 150);
    }
    showModal('approvePayoutModal');
}

function closeApproveModal() {
    hideModal('approvePayoutModal');
}

function formatRupiah(value) {
    return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
}

function appendDetailRow(container, label, value) {
    const row = document.createElement('div');
    const strong = document.createElement('strong');
    strong.textContent = `${label}: `;
    row.appendChild(strong);
    row.appendChild(document.createTextNode(value || '-'));
    container.appendChild(row);
}

async function showDetailModal(id) {
    const codeEl = document.getElementById('detailPayoutCode');
    const summaryEl = document.getElementById('detailSummaryBox');
    const riskEl = document.getElementById('detailRiskBox');
    const proofEl = document.getElementById('detailProofContainer');
    const timelineEl = document.getElementById('detailTimelineContainer');

    if (codeEl) codeEl.textContent = '...';
    if (summaryEl) summaryEl.textContent = 'Memuat detail...';
    if (riskEl) riskEl.textContent = '';
    if (proofEl) proofEl.innerHTML = '';
    if (timelineEl) timelineEl.innerHTML = '';
    showModal('payoutDetailModal');

    try {
        const res = await fetch(`${getPayoutsBaseUrl()}/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) throw new Error('Gagal memuat detail.');

        const data = await res.json();
        const payout = data.payout;
        if (!payout) throw new Error('Data tidak ditemukan.');

        if (codeEl) codeEl.textContent = payout.payout_code || `#${payout.id}`;
        if (summaryEl) {
            summaryEl.textContent = '';
            appendDetailRow(summaryEl, 'Seller', `${payout.seller_name} (${payout.seller_email})`);
            appendDetailRow(summaryEl, 'Status', payout.status_label);
            appendDetailRow(summaryEl, 'Tujuan', `${payout.method}${payout.bank_name ? ` (${payout.bank_name})` : ''} - ${payout.account_number} a.n ${payout.account_name}`);
            appendDetailRow(summaryEl, 'Gross / Komisi / Net', `${formatRupiah(payout.gross_amount)} / ${formatRupiah(payout.commission)} / ${formatRupiah(payout.net_amount)}`);
            if (payout.reference_number) appendDetailRow(summaryEl, 'No. Referensi', payout.reference_number);
            if (payout.admin_notes) appendDetailRow(summaryEl, 'Catatan Admin', payout.admin_notes);
            if (payout.rejection_reason) appendDetailRow(summaryEl, 'Alasan Penolakan', payout.rejection_reason);
        }

        if (riskEl && payout.risk) {
            const risk = payout.risk;
            riskEl.textContent = '';
            const hasAlert = risk.is_suspended || risk.active_disputes_count > 0 || risk.recent_account_change || !risk.balance_matched;
            riskEl.style.background = hasAlert ? '#fef2f2' : '#f0fdf4';
            riskEl.style.borderColor = hasAlert ? '#fecaca' : '#bbf7d0';
            riskEl.style.color = hasAlert ? '#991b1b' : '#166534';

            appendDetailRow(riskEl, 'Status Akun', risk.is_suspended ? 'Tersuspend' : 'Aktif');
            appendDetailRow(riskEl, 'Email Seller', risk.is_email_verified ? 'Terverifikasi' : 'Belum Diverifikasi');
            appendDetailRow(riskEl, 'Sengketa Aktif', `${risk.active_disputes_count} kasus (${formatRupiah(risk.active_disputes_amount)})`);
            appendDetailRow(riskEl, 'Perubahan Rekening', risk.recent_account_change ? `Ya (<24 jam sebelum pengajuan, ${risk.account_updated_at || '-'})` : (risk.account_updated_at || '-'));
            appendDetailRow(riskEl, 'Rekonsiliasi Saldo', `${formatRupiah(risk.recorded_balance)} (Tercatat) vs ${formatRupiah(risk.ledger_balance)} (Ledger) — ${risk.balance_matched ? 'Cocok' : 'Selisih!'}`);
        }

        if (proofEl && payout.has_transfer_proof && payout.transfer_proof_url) {
            const link = document.createElement('a');
            link.href = payout.transfer_proof_url;
            link.className = 'btn-act btn-approve';
            link.style.textDecoration = 'none';
            link.style.display = 'inline-flex';
            link.textContent = 'Unduh Bukti Transfer';
            proofEl.appendChild(link);
        }

        if (timelineEl) {
            const items = Array.isArray(payout.timeline) ? payout.timeline : [];
            if (items.length === 0) {
                const empty = document.createElement('div');
                empty.style.color = '#64748b';
                empty.textContent = 'Belum ada riwayat perubahan status.';
                timelineEl.appendChild(empty);
            } else {
                items.forEach(item => {
                    const entry = document.createElement('div');
                    const heading = document.createElement('div');
                    heading.style.fontWeight = '700';
                    heading.textContent = `${String(item.to_status || '').replace(/_/g, ' ')} — ${item.actor_name || 'Sistem'}`;
                    const meta = document.createElement('div');
                    meta.style.fontSize = '11px';
                    meta.style.color = '#94a3b8';
                    meta.textContent = item.created_at || '';
                    entry.appendChild(heading);
                    entry.appendChild(meta);
                    if (item.note) {
                        const note = document.createElement('div');
                        note.style.color = '#334155';
                        note.textContent = item.note;
                        entry.appendChild(note);
                    }
                    timelineEl.appendChild(entry);
                });
            }
        }
    } catch (err) {
        if (summaryEl) summaryEl.textContent = err.message || 'Gagal memuat detail payout.';
    }
}

function closeDetailModal() {
    hideModal('payoutDetailModal');
}

function toggleApprovePasswordVisibility() {
    const pwdInput = document.getElementById('approve_admin_password');
    const icon = document.getElementById('toggleApprovePasswordIcon');
    if (!pwdInput) return;

    if (pwdInput.type === 'password') {
        pwdInput.type = 'text';
        if (icon) icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        pwdInput.type = 'password';
        if (icon) icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

document.addEventListener('click', (event) => {
    const modalIds = [
        'rejectPayoutModal',
        'holdPayoutModal',
        'completePayoutModal',
        'reasonDetailModal',
        'approvePayoutModal',
        'payoutDetailModal',
    ];
    modalIds.forEach(id => {
        const modal = document.getElementById(id);
        if (modal && event.target === modal) hideModal(id);
    });
});
