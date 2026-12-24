<!-- ROW 3: VERIFIKASI AKUN -->
@php
    $isVerified = $user->email_verified_at !== null;
    $showOtpForm = ! $isVerified && (session('account_verify_otp_sent') || $errors->has('account_verify_otp') || $errors->has('account_verify'));
@endphp
<div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6 lg:gap-8 py-6 sm:py-8" id="account-verification-section">
    <div class="lg:col-span-4">
        <h3 class="text-sm font-bold text-slate-900">Verifikasi Akun</h3>
        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
            Verifikasi akun Anda menggunakan kode OTP email agar dapat login dengan Google secara aman.
        </p>
    </div>

    <div class="lg:col-span-8 max-w-2xl">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4 p-3.5 sm:p-4 rounded-xl border border-slate-200 bg-white shadow-xs">
            <div class="flex items-center gap-3 sm:gap-3.5 min-w-0">
                <div class="w-10 h-10 rounded-lg {{ $isVerified ? 'bg-emerald-50 border-emerald-200 text-emerald-600' : 'bg-amber-50 border-amber-200 text-amber-600' }} border flex items-center justify-center shrink-0">
                    <i class="fas {{ $isVerified ? 'fa-shield-check' : 'fa-envelope-open-text' }} text-base" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h4 class="text-sm font-bold text-slate-900">
                        {{ $isVerified ? 'Akun Terverifikasi' : 'Verifikasi Kode Email' }}
                    </h4>
                    <p class="text-xs text-slate-500 mt-0.5 break-all">
                        @if($isVerified)
                            Login dengan Google sudah aktif untuk <strong>{{ $user->email }}</strong>.
                        @else
                            Kirim kode 6 digit ke <strong>{{ $user->email }}</strong> untuk mengaktifkan login Google.
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex items-center justify-between sm:justify-end gap-2.5 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100 shrink-0">
                @if($isVerified)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <i class="fas fa-check-circle text-emerald-600" aria-hidden="true"></i> Terverifikasi
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                        <i class="fas fa-clock text-amber-600" aria-hidden="true"></i> Belum Verifikasi
                    </span>
                    <form action="{{ route('admin.account.verify.request-otp') }}" method="POST" class="m-0">
                        @csrf
                        <button
                            type="submit"
                            class="px-3.5 py-1.5 bg-[#ED842C] hover:bg-[#d07323] text-white text-xs font-bold rounded-lg transition inline-flex items-center gap-1.5 cursor-pointer"
                        >
                            <i class="fas fa-paper-plane text-[11px]" aria-hidden="true"></i>
                            {{ $showOtpForm ? 'Kirim Ulang' : 'Kirim Kode' }}
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if(! $isVerified && $showOtpForm)
            <div class="mt-4 border border-slate-200 rounded-xl p-4 sm:p-5 bg-white shadow-xs">
                @error('account_verify')
                    <p class="text-xs text-red-500 mb-3 font-medium flex items-center gap-1">
                        <i class="fas fa-circle-exclamation text-[11px]" aria-hidden="true"></i> {{ $message }}
                    </p>
                @enderror

                <form action="{{ route('admin.account.verify.confirm-otp') }}" method="POST" class="space-y-4">
                    @csrf

                    <div class="rounded-xl border border-blue-200 bg-blue-50/80 p-3.5">
                        <p class="text-xs text-blue-800 leading-relaxed">
                            Masukkan <strong>kode OTP 6 digit</strong> yang dikirim ke <strong>{{ $user->email }}</strong>. Kode berlaku selama <strong>10 menit</strong>.
                        </p>
                    </div>

                    <div>
                        <label for="account_verify_otp" class="block text-xs font-bold text-slate-700 mb-1.5">Kode Verifikasi (6 Digit)</label>
                        <input
                            type="text"
                            id="account_verify_otp"
                            name="account_verify_otp"
                            maxlength="6"
                            inputmode="numeric"
                            pattern="[0-9]{6}"
                            autocomplete="one-time-code"
                            class="w-full px-3.5 py-2.5 rounded-lg border text-center text-xl font-bold tracking-[0.5em] @error('account_verify_otp') border-red-300 ring-1 ring-red-300 @else border-slate-200 @enderror focus:ring-2 focus:ring-[#ED842C] focus:border-[#ED842C] outline-none transition text-slate-800"
                            placeholder="000000"
                            required
                        >
                        @error('account_verify_otp')
                            <p class="text-xs text-red-500 mt-1.5 font-medium flex items-center gap-1">
                                <i class="fas fa-circle-exclamation text-[11px]" aria-hidden="true"></i> {{ $message }}
                            </p>
                        @enderror
                    </div>

                    <div class="pt-1 flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                        <button
                            type="submit"
                            class="w-full sm:w-auto justify-center px-5 py-2.5 bg-[#ED842C] hover:bg-[#d07323] text-white text-xs font-bold rounded-lg transition shadow-xs inline-flex items-center gap-2 cursor-pointer"
                        >
                            <i class="fas fa-check text-[11px]" aria-hidden="true"></i> Verifikasi Akun
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</div>
