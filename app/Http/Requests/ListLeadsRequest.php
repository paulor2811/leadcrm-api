<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListLeadsRequest extends FormRequest
{
    public function rules(): array
    {
        // Valor de filtro desconhecido continua devolvendo lista vazia, para não quebrar clientes
        return [
            'status' => ['nullable', 'string', 'max:50'],
            'source' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
