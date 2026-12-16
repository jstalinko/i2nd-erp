<?php

namespace App\Http\Requests\Catalog;

use App\Enums\BarcodeType;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductBarcodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return $product !== null && ($this->user()?->can('update', $product) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        if ($this->has('barcode')) {
            $merged['barcode'] = trim((string) $this->input('barcode'));
        }
        if ($this->has('barcode_type')) {
            $merged['barcode_type'] = strtoupper(trim((string) $this->input('barcode_type')));
        }
        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'barcode' => [
                'required',
                'string',
                'max:120',
                Rule::unique('product_barcodes', 'barcode')->where(
                    static fn ($q) => $q->where('company_id', $product->company_id)
                ),
            ],
            'barcode_type' => ['required', Rule::enum(BarcodeType::class)],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
