let pendingAdminForm = null;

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
