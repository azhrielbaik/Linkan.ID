<?php

namespace App\Http\Requests\Shortlink;

use App\Models\Appearance;
use App\Models\Shortlink;
use Illuminate\Foundation\Http\FormRequest;

class StoreShortlinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'slug' => [
                'required',
                'string',
                'alpha_dash',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $normalized = strtolower((string) $value);
                    if (in_array($normalized, Shortlink::RESERVED_SLUGS, true)) {
                        $fail('Slug ini dicadangkan oleh sistem dan tidak dapat digunakan.');

                        return;
                    }
                    if (Shortlink::whereRaw('LOWER(slug) = ?', [$normalized])->exists()) {
                        $fail('Slug shortlink ini sudah digunakan.');

                        return;
                    }
                    if (Appearance::whereRaw('LOWER(alias) = ?', [$normalized])->exists()) {
                        $fail('Slug ini sudah digunakan oleh alamat microsite lain.');
                    }
                },
            ],
            'destination' => 'required|string|url:http,https|max:2048',
        ];
    }
}
