<?php

namespace App\Http\Requests\Shortlink;

use App\Models\Appearance;
use App\Models\Shortlink;
use Illuminate\Foundation\Http\FormRequest;

class UpdateShortlinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $shortlink = $this->route('shortlink');
        $shortlinkId = $shortlink instanceof Shortlink ? $shortlink->id : $shortlink;

        return [
            'title' => 'nullable|string|max:255',
            'slug' => [
                'required',
                'string',
                'alpha_dash',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) use ($shortlinkId): void {
                    $normalized = strtolower((string) $value);
                    if (in_array($normalized, Shortlink::RESERVED_SLUGS, true)) {
                        $fail('Slug ini dicadangkan oleh sistem dan tidak dapat digunakan.');

                        return;
                    }
                    if (Shortlink::whereRaw('LOWER(slug) = ?', [$normalized])->where('id', '!=', $shortlinkId)->exists()) {
                        $fail('Slug shortlink ini sudah digunakan.');

                        return;
                    }
                    if (Appearance::whereRaw('LOWER(alias) = ?', [$normalized])->exists()) {
                        $fail('Slug ini sudah digunakan oleh alamat microsite lain.');
                    }
                },
            ],
            'password' => 'nullable|string|max:128',
            'password_section_submitted' => 'nullable|boolean',
            'remove_password' => 'nullable|boolean',
            'expires_at' => 'nullable|date',
        ];
    }
}
