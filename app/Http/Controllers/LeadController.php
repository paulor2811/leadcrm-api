<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListLeadsRequest;
use App\Http\Requests\StoreLeadRequest;
use App\Http\Requests\UpdateLeadRequest;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController extends Controller
{
    private const STREAM_ABOVE = 1000;

    public function index(ListLeadsRequest $request)
    {
        $query = Lead::query();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }

        if ($request->filled('search')) {
            $query->search($request->search);
        }

        // O id desempata datas iguais, para um lead não repetir nem sumir entre páginas
        $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        // Paginação opcional: sem os parâmetros, os clientes atuais recebem o mesmo de antes
        if (! $request->hasAny(['page', 'per_page'])) {
            // Busca um a mais que o limite para saber se a lista é grande, sem consulta extra
            $leads = (clone $query)->limit(self::STREAM_ABOVE + 1)->get();

            if ($leads->count() > self::STREAM_ABOVE) {
                return $this->stream($query);
            }

            return response()->json([
                'data' => $leads,
                'total' => $leads->count(),
                'summary' => $this->summary(),
            ]);
        }

        $page = $query->paginate($request->integer('per_page', 50));

        return response()->json([
            'data' => $page->items(),
            'total' => $page->total(),
            'summary' => $this->summary(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    // Mesma resposta, escrita lead a lead: a memória não cresce com o tamanho da base
    private function stream(Builder $query): StreamedResponse
    {
        return response()->stream(function () use ($query) {
            $total = 0;
            echo '{"data":[';

            foreach ($query->cursor() as $lead) {
                echo($total++ ? ',' : '').$lead->toJson();
            }

            echo '],"total":'.$total.',"summary":'.json_encode($this->summary()).'}';
        }, 200, ['Content-Type' => 'application/json']);
    }

    private function summary(): array
    {
        $counts = Lead::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(Lead::STATUSES)
            ->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)])
            ->all();
    }

    public function show($id)
    {
        $lead = Lead::find($id);

        if (! $lead) {
            return response()->json(['message' => 'Lead não encontrado'], 404);
        }

        return new LeadResource($lead);
    }

    public function store(StoreLeadRequest $request)
    {
        $data = $request->validated();
        $data['status'] ??= 'NEW';

        $lead = Lead::create($data);
        Log::info('Lead criado', ['lead_id' => $lead->id]);

        return response()->json($lead, 201);
    }

    public function update(UpdateLeadRequest $request)
    {
        $lead = $request->lead();
        $data = $request->validated();

        // Leads ganhos ou perdidos não mudam mais de status; os outros dados continuam editáveis
        // São duas gravações: se a segunda falhar, o status também volta atrás
        return DB::transaction(function () use ($lead, $data) {
            // A condição vai no próprio UPDATE: outra requisição pode fechar o lead depois da leitura
            if (isset($data['status']) && $data['status'] !== $lead->status
                && ! Lead::whereKey($lead->id)->whereNotIn('status', Lead::CLOSED_STATUSES)->update(['status' => $data['status']])) {
                return response()->json(['message' => 'Não é possível alterar o status de um lead finalizado'], 400);
            }

            $lead->update($data);
            Log::info('Lead alterado', ['lead_id' => $lead->id, 'fields' => array_keys($data)]);

            return response()->json($lead);
        });
    }

    public function destroy($id)
    {
        $lead = Lead::find($id);

        if (! $lead) {
            return response()->json(['message' => 'Lead não encontrado'], 404);
        }

        $lead->delete();
        Log::info('Lead removido', ['lead_id' => $lead->id]);

        return response()->json(['message' => 'Lead removido com sucesso']);
    }
}
