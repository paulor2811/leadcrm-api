<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class CrmApiClient
{
    /**
     * Percorre todas as páginas do CRM, uma de cada vez, sem carregar a base inteira na memória.
     */
    public function getLeads(): iterable
    {
        $page = 1;

        do {
            $response = Http::withToken(config('services.crm_api.token'))
                ->acceptJson()
                ->timeout(10)
                // Só vale tentar de novo em falha temporária; token errado (4xx) não se resolve sozinho
                ->retry(3, 500, fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()))
                ->get(config('services.crm_api.url') . '/leads', [
                    'page' => $page,
                    'per_page' => 100,
                ])
                ->throw();

            $leads = $response->json('data');

            if (! is_array($leads)) {
                throw new UnexpectedValueException('Resposta do CRM sem a lista de leads.');
            }

            foreach ($leads as $lead) {
                yield $lead;
            }
        } while ($page++ < (int) $response->json('meta.last_page', 1));
    }

    public function getSources(): array
    {
        $response = Http::withToken(config('services.crm_api.token'))
            ->acceptJson()
            ->get(config('services.crm_api.url') . '/sources');

        return collect($response->json('data'))->pluck('code')->all();
    }
}
