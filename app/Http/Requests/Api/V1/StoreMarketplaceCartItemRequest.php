<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreMarketplaceCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'uuid'],
            'variant_id' => ['nullable', 'uuid'],
            'variant_size_id' => ['nullable', 'uuid', 'required_with:variant_id'],
            'product_size_id' => ['nullable', 'uuid'],
            'quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
