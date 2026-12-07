<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Services\CrmApiClient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:255']);

        $query = Lead::query();

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('source')) {
            $query->where('source', $request->source);
        }

        if ($request->has('search')) {
            $term = '%'.$request->search.'%';

            // Agrupado para o OR não anular os filtros de status e origem
            $query->where(function ($query) use ($term) {
                $query->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('company', 'like', $term);
            });
        }

        $leads = $query->orderBy('created_at', 'desc')->get();

        $summary = [];
        foreach (Lead::STATUSES as $status) {
            $summary[$status] = Lead::where('status', $status)->count();
        }

        return response()->json([
            'data' => $leads,
            'total' => $leads->count(),
            'summary' => $summary,
        ]);
    }

    public function show($id)
    {
        $lead = Lead::find($id);

        if (!$lead) {
            return response()->json(['message' => 'Lead não encontrado'], 404);
        }

        return new LeadResource($lead);
    }

    public function store(StoreLeadRequest $request)
    {
        $data = $request->validated();
        $data['status'] ??= 'NEW';

        $lead = Lead::create($data);

        return response()->json($lead, 201);
    }

    public function update(Request $request, CrmApiClient $crm, $id)
    {
        $lead = Lead::find($id);

        if (!$lead) {
            return response()->json(['error' => 'Lead not found'], 404);
        }

        // A origem atual segue válida mesmo que tenha saído do cadastro do CRM
        $sources = $request->has('source') ? array_merge($crm->getSources(), [$lead->source]) : [];

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'email', Rule::unique('leads', 'email')->ignore($lead->id)->withoutTrashed()],
            'phone' => 'nullable|string',
            'company' => 'nullable|string',
            'source' => ['sometimes', 'string', Rule::in($sources)],
            'status' => 'sometimes|string|in:' . implode(',', Lead::STATUSES),
            'notes' => 'nullable|string',
        ]);

        // Leads ganhos ou perdidos não mudam mais de status; os outros dados continuam editáveis
        if ($lead->isClosed() && isset($data['status']) && $data['status'] !== $lead->status) {
            return response()->json(['message' => 'Não é possível alterar o status de um lead finalizado'], 400);
        }

        $lead->update($data);

        return response()->json($lead);
    }

    public function destroy($id)
    {
        $lead = Lead::findOrFail($id);
        $lead->delete();

        return response()->json(['message' => 'Lead removido com sucesso']);
    }
}
