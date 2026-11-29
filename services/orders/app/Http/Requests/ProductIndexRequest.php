<?php

namespace App\Http\Requests;

use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

#[QueryParameter('search', description: 'Parte del nombre o del SKU, sin distinguir mayúsculas.', example: 'teclado')]
#[QueryParameter('min_price', description: 'Precio mínimo en USD, inclusive, con hasta dos decimales.', example: 20)]
#[QueryParameter('max_price', description: 'Precio máximo en USD, inclusive. Si se indica un mínimo, el máximo debe ser mayor o igual.', example: 80)]
#[QueryParameter('page', default: 1)]
#[QueryParameter('per_page', default: 15)]
class ProductIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', Rule::when($this->filled('min_price'), 'gte:min_price')],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
