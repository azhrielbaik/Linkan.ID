let pendingAdminForm = null;

function openAdminDetailModal(detailUrl) {
    const modal = document.getElementById('adminDetailModal');
    const loading = document.getElementById('adminDetailLoading');
    const errorBox = document.getElementById('adminDetailError');
    const content = document.getElementById('adminDetailContent');

    if (!modal) return;

    if (loading) loading.hidden = false;
    if (errorBox) {
        errorBox.hidden = true;
        errorBox.textContent = '';
    }
    if (content) content.hidden = true;

    modal.classList.add('show');

    fetch(detailUrl, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    })
        .then(async (response) => {
            if (!response.ok) {
                throw new Error(`Gagal memuat detail admin (${response.status}).`);
            }

            return response.json();
        })
        .then((data) => {
            renderAdminDetail(data);
            if (loading) loading.hidden = true;
            if (content) content.hidden = false;
        })
        .catch((error) => {
            if (loading) loading.hidden = true;
            if (errorBox) {
                errorBox.hidden = false;
                errorBox.textContent = error.message || 'Gagal memuat detail admin.';
            }
        });
}

function closeAdminDetailModal() {
    const modal = document.getElementById('adminDetailModal');
    if (modal) modal.classList.remove('show');
}

function renderAdminDetail(data) {
    const admin = data.admin;
    const actions = data.actions;

    setText('adminDetailName', admin.name);
    setText('adminDetailEmail', admin.email);
    setText('adminDetailRoleBadge', admin.role_label);
    setText('adminDetailLastLogin', admin.last_login);
    setText('adminDetailCreatedAt', admin.created_at);
    setText('adminDetailSessionCount', admin.session_count);

    const status = document.getElementById('adminDetailStatus');
    if (status) {
        status.textContent = admin.is_active ? 'Aktif' : 'Dinonaktifkan';
        status.className = admin.is_active ? 'admin-status-active' : 'admin-status-inactive';
    }

    const actionSection = document.getElementById('adminDetailActions');
    if (actionSection) actionSection.hidden = admin.is_super_admin;

    const statusForm = document.getElementById('adminDetailStatusForm');
    const resetPasswordForm = document.getElementById('adminDetailResetPasswordForm');
    const revokeSessionsForm = document.getElementById('adminDetailRevokeSessionsForm');
    if (statusForm) statusForm.action = actions.status_url;
    if (resetPasswordForm) resetPasswordForm.action = actions.reset_password_url;
    if (revokeSessionsForm) revokeSessionsForm.action = actions.revoke_sessions_url;

    const statusButton = document.getElementById('adminDetailStatusButton');
    const statusIcon = document.getElementById('adminDetailStatusIcon');
    if (statusButton) {
        statusButton.dataset.actionSummary = admin.is_active
            ? `menonaktifkan akun admin ${admin.name}`
            : `mengaktifkan akun admin ${admin.name}`;
        statusButton.className = `admin-action-button ${admin.is_active ? 'admin-action-danger' : 'admin-action-success'}`;
    }
    if (statusIcon) {
        statusIcon.className = `fas fa-${admin.is_active ? 'user-slash' : 'user-check'}`;
    }
    setText('adminDetailStatusLabel', admin.is_active ? 'Nonaktifkan Admin' : 'Aktifkan Admin');
    setText(
        'adminDetailStatusDescription',
        admin.is_active ? 'Blokir akses login akun ini.' : 'Izinkan akun ini login kembali.'
    );

    const activityLink = document.getElementById('adminDetailActivityLink');
    if (activityLink) activityLink.href = actions.activity_url;

    renderAdminActivity(data.activity_logs);
}

function renderAdminActivity(activityLogs) {
    const rows = document.getElementById('adminDetailActivityRows');
    if (!rows) return;

    rows.replaceChildren();

    if (!activityLogs.length) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 3;
        cell.className = 'admin-empty-state';
        cell.textContent = 'Belum ada aktivitas admin.';
        row.appendChild(cell);
        rows.appendChild(row);
        return;
    }

    activityLogs.forEach((log) => {
        const row = document.createElement('tr');
        const timeCell = document.createElement('td');
        const actionCell = document.createElement('td');
        const descriptionCell = document.createElement('td');
        const actionBadge = document.createElement('span');

        timeCell.textContent = log.created_at;
        actionBadge.className = 'admin-role-badge';
        actionBadge.textContent = log.action;
        actionCell.appendChild(actionBadge);
        descriptionCell.textContent = log.description;

        row.append(timeCell, actionCell, descriptionCell);
        rows.appendChild(row);
    });
}

function setText(id, value) {
    const element = document.getElementById(id);
    if (element) element.textContent = value ?? '';
}

function openAdminVerificationModal(form, actionSummary) {
    if (!form || !form.checkValidity()) {
        if (form) form.reportValidity();
        return;
    }

    pendingAdminForm = form;

    const summary = document.getElementById('adminActionSummary');
    const passwordInput = document.getElementById('modal_admin_verification_password');
    const errorBox = document.getElementById('adminVerificationError');
    const modal = document.getElementById('adminVerificationModal');

    if (summary) summary.textContent = actionSummary;
    if (passwordInput) passwordInput.value = '';
    if (errorBox) errorBox.style.display = 'none';

    if (modal) {
        modal.classList.add('show');
        setTimeout(() => {
            if (passwordInput) passwordInput.focus();
        }, 150);
    }
}

function closeAdminVerificationModal() {
    const modal = document.getElementById('adminVerificationModal');
    if (modal) modal.classList.remove('show');
    pendingAdminForm = null;
}

function toggleAdminVerificationPasswordVisibility() {
    const passwordInput = document.getElementById('modal_admin_verification_password');
    const icon = document.getElementById('toggleAdminVerificationPasswordIcon');

    if (!passwordInput || !icon) return;

    const isPassword = passwordInput.type === 'password';
    passwordInput.type = isPassword ? 'text' : 'password';
    icon.classList.toggle('fa-eye', !isPassword);
    icon.classList.toggle('fa-eye-slash', isPassword);
}

function submitAdminVerification() {
    const passwordInput = document.getElementById('modal_admin_verification_password');
    const errorBox = document.getElementById('adminVerificationError');
    const password = passwordInput ? passwordInput.value : '';

    if (!password.trim()) {
        if (errorBox) {
            errorBox.textContent = 'Silakan masukkan password Super Admin terlebih dahulu.';
            errorBox.style.display = 'block';
        }
        if (passwordInput) passwordInput.focus();
        return;
    }

    if (!pendingAdminForm) {
        closeAdminVerificationModal();
        return;
    }

    const hiddenPassword = pendingAdminForm.querySelector('input[name="admin_password"]');
    if (hiddenPassword) hiddenPassword.value = password;

    pendingAdminForm.submit();
}
