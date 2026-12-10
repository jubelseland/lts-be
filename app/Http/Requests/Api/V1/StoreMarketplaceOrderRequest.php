<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreMarketplaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'items' => ['required_unless:use_cart,true', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.variant_id' => ['nullable', 'uuid'],
            'items.*.variant_size_id' => ['nullable', 'uuid', 'required_with:items.*.variant_id'],
            'items.*.product_size_id' => ['nullable', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'use_cart' => ['sometimes', 'boolean'],
        ];
    }
}
