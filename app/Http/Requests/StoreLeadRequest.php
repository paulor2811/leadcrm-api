<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Services\CrmApiClient;
use App\Support\LeadRules;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends LeadRequest
{
    public function rules(CrmApiClient $crm): array
    {
        return [
            'name' => ['bail', 'required', ...LeadRules::NAME],
            'email' => ['bail', 'required', ...LeadRules::EMAIL, $this->uniqueEmail()],
            'phone' => ['bail', 'nullable', ...LeadRules::PHONE],
            'company' => ['bail', 'nullable', ...LeadRules::COMPANY],
            // As origens são cadastradas pelo marketing no CRM central.
            // 'string' antes do Rule::in: o Laravel 9 compara de forma frouxa (alerta do composer audit).
            'source' => ['bail', 'required', 'string', Rule::in($crm->getSources())],
            'status' => ['bail', 'nullable', 'string', Rule::in(Lead::STATUSES)],
            'notes' => ['bail', 'nullable', ...LeadRules::NOTES],
        ];
    }
}
