<?php

namespace App\Http\Requests\AdminSeller;

use App\Models\PlatformSetting;
use App\Models\UserPayoutDetail;
use App\Services\AdminSeller\SellerBalanceService;
use Illuminate\Foundation\Http\FormRequest;

class PayoutWithdrawRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $user = $this->user();
        $balanceService = app(SellerBalanceService::class);
        $currentBalance = $balanceService->getBreakdown((int) $user->id)['available_balance'];
        $minWithdraw = (float) PlatformSetting::get('min_withdraw_amount', 10000);
        $hasSavedMethod = UserPayoutDetail::where('user_id', $user->id)->exists();

        return [
            'amount_raw' => ['required', 'numeric', 'min:'.$minWithdraw, 'max:'.$currentBalance],
            'current_password' => 'required|string',
            'method' => [$hasSavedMethod ? 'nullable' : 'required', 'string', 'in:Bank,DANA,ShopeePay'],
            'account_detail' => [$hasSavedMethod ? 'nullable' : 'required', 'string', 'max:255'],
            'account_name' => [$hasSavedMethod ? 'nullable' : 'required', 'string', 'max:255'],
            'bank_name' => [$hasSavedMethod ? 'nullable' : 'required_if:method,Bank', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        $minWithdraw = (float) PlatformSetting::get('min_withdraw_amount', 10000);

        return [
            'amount_raw.min' => 'Jumlah penarikan minimal Rp '.number_format($minWithdraw, 0, ',', '.').'.',
            'amount_raw.max' => 'Jumlah penarikan melebihi saldo yang tersedia.',
            'current_password.required' => 'Kata sandi akun wajib dimasukkan untuk konfirmasi penarikan dana.',
            'method.required' => 'Silakan pilih metode penarikan terlebih dahulu.',
            'method.in' => 'Metode penarikan tidak valid.',
            'account_detail.required' => 'Nomor rekening atau nomor HP tujuan wajib diisi.',
            'account_detail.string' => 'Detail akun/nomor telepon harus berupa teks.',
            'account_detail.max' => 'Detail akun/nomor telepon terlalu panjang.',
            'account_name.required' => 'Nama pemilik rekening/akun wajib diisi.',
            'account_name.string' => 'Nama akun harus berupa teks.',
            'account_name.max' => 'Nama akun terlalu panjang.',
            'bank_name.required_if' => 'Nama bank wajib dipilih atau diisi untuk metode Transfer Bank.',
            'bank_name.string' => 'Nama bank harus berupa teks.',
            'bank_name.max' => 'Nama bank terlalu panjang.',
        ];
    }
}
