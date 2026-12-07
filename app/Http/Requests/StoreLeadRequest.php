<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Services\CrmApiClient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(CrmApiClient $crm)
    {
        // As origens são cadastradas pelo marketing no CRM central
        $sources = $crm->getSources();

        return [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('leads', 'email')->withoutTrashed()],
            'phone' => 'nullable|string|max:20',
            'company' => 'nullable|string|max:255',
            // 'string' antes do Rule::in: o Laravel 9 compara de forma frouxa (alerta do composer audit)
            'source' => ['required', 'string', Rule::in($sources)],
            'status' => ['nullable', 'string', Rule::in(Lead::STATUSES)],
            'notes' => 'nullable|string',
        ];
    }
}
