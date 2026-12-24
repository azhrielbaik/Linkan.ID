<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDigitalProductRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'photos' => 'nullable|array|max:5',
            'photos.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'existing_media' => 'nullable|string',
            'title' => 'required|string|max:200',
            'description' => ['nullable', 'string', function ($attribute, $value, $fail) {
                if (str_word_count(strip_tags(html_entity_decode($value))) > 250) {
                    $fail('Deskripsi produk tidak boleh lebih dari 250 kata.');
                }
            }],
            'platform_type' => 'required|string|in:upload,other',
            'platform_url' => 'nullable|url|max:255|required_if:platform_type,other',
            'platform_file' => [
                'nullable',
                'file',
                'mimes:pdf,doc,docx,jpg,jpeg,png,zip,rar',
                'max:51200',
                Rule::requiredIf(fn () => $this->input('platform_type') === 'upload' && ! $this->filled('uploaded_deliverable_path')),
            ],
            'uploaded_deliverable_path' => 'nullable|string|max:500',
            'price_raw' => 'required|numeric',
            'sale_price_raw' => 'nullable|numeric',
            'pricing_type' => 'nullable|string|in:fixed,pwyw',
            'price_min_raw' => 'nullable|numeric|min:0',
            'price_max_raw' => 'nullable|numeric|min:0',
            'is_scheduled' => 'nullable|boolean',
            'start_time' => 'nullable|date',
            'end_time' => 'nullable|date',
            'has_quantity_limit' => 'nullable|boolean',
            'quantity' => 'nullable|integer|min:0|required_if:has_quantity_limit,1',
            'button_text' => 'required|string|max:50',
        ];
    }
}
