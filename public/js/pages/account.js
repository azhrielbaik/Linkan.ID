/**
 * Account Settings Scripts
 */

function togglePasswordVisibility(fieldId, buttonElement) {
    const input = document.getElementById(fieldId);
    if (!input) return;

    const icon = buttonElement.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }
}

function toggleEmailChangeForm() {
    const collapse = document.getElementById('email-change-collapse');
    const btn = document.getElementById('btn-toggle-email');
    if (!collapse) return;

    if (collapse.classList.contains('hidden')) {
        collapse.classList.remove('hidden');
        if (btn) {
            btn.innerHTML = '<i class="fas fa-times text-slate-400 text-[11px]"></i> Tutup';
        }
    } else {
        collapse.classList.add('hidden');
        if (btn) {
            btn.innerHTML = '<i class="fas fa-pen text-slate-400 text-[11px]"></i> Ganti Email';
        }
    }
}

function showDisconnectGoogleModal() {
    const modal = document.getElementById('disconnectGoogleModal');
    if (modal) {
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
}

function closeDisconnectGoogleModal() {
    const modal = document.getElementById('disconnectGoogleModal');
    if (modal) {
        modal.style.display = 'none';
        document.body.style.overflow = '';
    }
}

function showDeletePopup() {
    const modal = document.getElementById('deleteConfirmationModal');
    if (modal) {
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
}

function closeDeletePopup() {
    const modal = document.getElementById('deleteConfirmationModal');
    if (modal) {
        modal.style.display = 'none';
        document.body.style.overflow = '';
    }
}

// Close on backdrop overlay click
window.addEventListener('click', function(event) {
    const deleteModal = document.getElementById('deleteConfirmationModal');
    const googleModal = document.getElementById('disconnectGoogleModal');
    if (event.target === deleteModal) {
        closeDeletePopup();
    }
    if (event.target === googleModal) {
        closeDisconnectGoogleModal();
    }
});

// Close on ESC key press
window.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeDeletePopup();
        closeDisconnectGoogleModal();
    }
});

function setCurrentPasswordError(message) {
    const input = document.getElementById('current_password');
    const serverError = document.getElementById('current_password_server_error');
    const clientError = document.getElementById('current_password_client_error');

    if (serverError) serverError.classList.add('hidden');
    if (!clientError) return;

    if (!message) {
        clientError.classList.add('hidden');
        clientError.textContent = '';
        if (input) input.classList.remove('border-red-300', 'ring-1', 'ring-red-300');
        if (input) input.classList.add('border-slate-200');
        return;
    }

    const icon = document.createElement('i');
    icon.className = 'fas fa-circle-exclamation text-[11px]';
    clientError.replaceChildren(icon, document.createTextNode(' ' + message));
    clientError.classList.remove('hidden');
    if (input) {
        input.classList.remove('border-slate-200');
        input.classList.add('border-red-300', 'ring-1', 'ring-red-300');
    }
}

function toggleNewPasswordStep(isUnlocked) {
    const currentInput = document.getElementById('current_password');
    const newFieldsWrap = document.getElementById('new-password-fields-wrapper');
    const newPasswordInput = document.getElementById('password');
    const confirmInput = document.getElementById('password_confirmation');
    const verifyBtn = document.getElementById('btn-verify-current-password');
    const saveBtn = document.getElementById('btn-save-password');
    const verifiedMsg = document.getElementById('current_password_verified_msg');

    if (currentInput) {
        currentInput.readOnly = isUnlocked;
        currentInput.classList.toggle('bg-slate-50', isUnlocked);
    }

    if (newFieldsWrap) newFieldsWrap.classList.toggle('hidden', !isUnlocked);
    if (verifiedMsg) verifiedMsg.classList.toggle('hidden', !isUnlocked);

    [newPasswordInput, confirmInput].forEach(el => {
        if (!el) return;
        el.disabled = !isUnlocked;
        el.required = isUnlocked;
        if (!isUnlocked) el.value = '';
    });

    if (verifyBtn) {
        verifyBtn.classList.toggle('hidden', isUnlocked);
        verifyBtn.classList.toggle('inline-flex', !isUnlocked);
    }
    if (saveBtn) {
        saveBtn.classList.toggle('hidden', !isUnlocked);
        saveBtn.classList.toggle('inline-flex', isUnlocked);
    }

    if (isUnlocked && newPasswordInput) {
        newPasswordInput.focus();
    } else if (!isUnlocked && currentInput) {
        currentInput.focus();
    }
}

function resetPasswordVerification() {
    setCurrentPasswordError('');
    toggleNewPasswordStep(false);
}

function verifyCurrentPassword() {
    const form = document.getElementById('account-password-form');
    const input = document.getElementById('current_password');
    const verifyBtn = document.getElementById('btn-verify-current-password');
    if (!form || !input || !verifyBtn) return;

    const currentPassword = input.value;
    if (!currentPassword) {
        setCurrentPasswordError('Password saat ini wajib diisi.');
        input.focus();
        return;
    }

    setCurrentPasswordError('');
    const originalHtml = verifyBtn.innerHTML;
    verifyBtn.disabled = true;
    verifyBtn.innerHTML = '<i class="fas fa-circle-notch fa-spin text-[11px]"></i> Memverifikasi...';

    const verifyUrl = form.dataset.verifyUrl || '/admin/account/password/verify';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || form.querySelector('input[name="_token"]')?.value
        || '';

    fetch(verifyUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify({ current_password: currentPassword }),
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                toggleNewPasswordStep(true);
                return;
            }
            if (res.status === 429) {
                setCurrentPasswordError('Terlalu banyak percobaan. Silakan tunggu sebentar lalu coba lagi.');
                return;
            }
            setCurrentPasswordError(data.message || 'Password saat ini tidak sesuai.');
            input.focus();
        })
        .catch(() => {
            setCurrentPasswordError('Terjadi kesalahan koneksi. Silakan coba lagi.');
        })
        .finally(() => {
            verifyBtn.disabled = false;
            verifyBtn.innerHTML = originalHtml;
        });
}

function bindAccountPasswordEnterKey() {
    const form = document.getElementById('account-password-form');
    const currentInput = document.getElementById('current_password');
    if (!form || !currentInput || form.dataset.pwdStepBound) return;

    form.dataset.pwdStepBound = 'true';
    currentInput.addEventListener('keydown', function (event) {
        const newFieldsWrap = document.getElementById('new-password-fields-wrapper');
        if (event.key === 'Enter' && newFieldsWrap && newFieldsWrap.classList.contains('hidden')) {
            event.preventDefault();
            verifyCurrentPassword();
        }
    });
}

document.addEventListener('DOMContentLoaded', bindAccountPasswordEnterKey);
document.addEventListener('turbo:load', bindAccountPasswordEnterKey);
