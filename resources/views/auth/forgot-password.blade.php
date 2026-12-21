<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Linkan.ID</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/auth/forgot-password.css') }}">
</head>
<body>
    <div class="split-container">
        <!-- Left Side: Form -->
        <div class="form-side">
            <div class="form-wrapper">
                <h1 class="auth-title">Forgot Password</h1>
                <p class="auth-subtitle">Please enter You email adress to recieve a verification card</p>

                @if (session('status'))
                    <div class="status-box" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if (isset($errors) && $errors->any())
                    <div class="error-box" role="alert">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('password.request-otp') }}" id="forgotPasswordForm">
                    @csrf
                    <div class="form-group">
                        <input type="email" name="email" class="auth-pill-input" value="{{ old('email') }}" required autocomplete="email" autofocus>
                    </div>

                    <button type="submit" class="auth-pill-btn" id="sendOtpBtn">Send</button>
                    <p class="auth-loading-hint" id="sendLoadingHint" style="display: none;">Mohon tunggu, sedang mengirim kode OTP ke email Anda...</p>
                </form>

                <div class="auth-bottom-wrap">
                    <a href="{{ route('login') }}" class="auth-bottom-link">Try another way</a>
                </div>
            </div>
        </div>

        <!-- Right Side: Orange Showcase -->
        <div class="mockup-side">
            <div class="mockup-wrapper">
                <img src="{{ asset('images/Login/Group 18.png') }}" alt="Linkan.ID Showcase" class="mockup-image floating-animation">
            </div>
        </div>
    </div>

    @if (session('otp_failed'))
        <div class="otp-modal-overlay" id="otpFailedModal" role="alertdialog" aria-modal="true" aria-labelledby="otpFailedTitle">
            <div class="otp-modal-card">
                <div class="otp-modal-icon" aria-hidden="true">!</div>
                <h2 class="otp-modal-title" id="otpFailedTitle">Kode OTP Gagal Dikirim</h2>
                <p class="otp-modal-desc">{{ session('otp_failed') }}</p>
                <button type="button" class="otp-modal-btn" id="closeOtpFailedModal">Coba Lagi</button>
            </div>
        </div>
    @endif

    <script>
        document.getElementById('forgotPasswordForm')?.addEventListener('submit', function () {
            const btn = document.getElementById('sendOtpBtn');
            const hint = document.getElementById('sendLoadingHint');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Sending...';
            }
            if (hint) {
                hint.style.display = 'block';
            }
        });

        const otpFailedModal = document.getElementById('otpFailedModal');
        const closeOtpFailedBtn = document.getElementById('closeOtpFailedModal');
        if (otpFailedModal && closeOtpFailedBtn) {
            closeOtpFailedBtn.focus();
            const closeModal = function () {
                otpFailedModal.remove();
                document.querySelector('input[name="email"]')?.focus();
            };
            closeOtpFailedBtn.addEventListener('click', closeModal);
            otpFailedModal.addEventListener('click', function (event) {
                if (event.target === otpFailedModal) {
                    closeModal();
                }
            });
        }
    </script>
</body>
</html>
