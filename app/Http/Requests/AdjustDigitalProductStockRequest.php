<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustDigitalProductStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'has_quantity_limit' => 'nullable|boolean',
            'mode' => 'required_if:has_quantity_limit,1|nullable|in:add,subtract,set',
            'amount' => 'required_with:mode|nullable|integer|min:0|max:10000000',
            'reason' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'mode.required_if' => 'Pilih mode perubahan stok (Tambah, Kurangi, atau Opname).',
            'mode.in' => 'Mode perubahan stok tidak valid.',
            'amount.required_with' => 'Masukkan jumlah stok yang valid.',
            'amount.integer' => 'Jumlah stok hanya boleh berisi angka bulat.',
            'amount.min' => 'Jumlah stok tidak boleh negatif.',
            'amount.max' => 'Jumlah stok maksimal 10.000.000.',
            'reason.max' => 'Catatan maksimal 255 karakter.',
        ];
    }
}

