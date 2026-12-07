<?php

namespace App\Http\Requests;

use App\Models\Lead;
use App\Services\CrmApiClient;
use App\Support\LeadRules;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateLeadRequest extends LeadRequest
{
    private ?Lead $lead = null;

    public function lead(): Lead
    {
        // Lead inexistente responde 404 antes de validar os campos
        return $this->lead ??= Lead::find($this->route('id'))
            ?? throw new HttpResponseException(response()->json(['error' => 'Lead not found'], 404));
    }

    public function rules(CrmApiClient $crm): array
    {
        $lead = $this->lead();

        // A origem atual segue válida mesmo que tenha saído do cadastro do CRM
        $sources = $this->has('source') ? array_merge($crm->getSources(), [$lead->source]) : [];

        return [
            'name' => ['bail', 'sometimes', 'required', ...LeadRules::NAME],
            'email' => ['bail', 'sometimes', 'required', ...LeadRules::EMAIL, $this->uniqueEmail($lead)],
            'phone' => ['bail', 'nullable', ...LeadRules::PHONE],
            'company' => ['bail', 'nullable', ...LeadRules::COMPANY],
            'source' => ['bail', 'sometimes', 'required', 'string', Rule::in($sources)],
            'status' => ['bail', 'sometimes', 'required', 'string', Rule::in(Lead::STATUSES)],
            'notes' => ['bail', 'nullable', ...LeadRules::NOTES],
        ];
    }
}
