<?php

namespace App\Services;

use App\Models\Lead;
use App\Support\LeadRules;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;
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
                ->get(config('services.crm_api.url').'/leads', [
                    'page' => $page,
                    'per_page' => 100,
                ])
                ->throw();

            $leads = $response->json('data');

            if (! is_array($leads)) {
                throw new UnexpectedValueException('Resposta do CRM sem a lista de leads.');
            }

            // Página vazia encerra, mesmo que o CRM informe mais páginas
            if ($leads === []) {
                return;
            }

            foreach ($leads as $lead) {
                yield $lead;
            }
        } while ($page++ < (int) $response->json('meta.last_page', 1));
    }

    /**
     * Origens cadastradas no CRM, em cache para a criação de leads não depender dele.
     */
    public function getSources(): array
    {
        if ($cached = Cache::get('crm.sources')) {
            return $cached;
        }

        try {
            $response = Http::withToken(config('services.crm_api.token'))
                ->acceptJson()
                ->timeout(5)
                ->get(config('services.crm_api.url').'/sources')
                ->throw();

            $sources = collect($response->json('data'))->pluck('code')
                ->filter(fn ($code) => is_string($code) && preg_match(LeadRules::SOURCE_CODE, $code))
                ->values()
                ->all();

            if ($sources === []) {
                throw new UnexpectedValueException('Resposta do CRM sem origens.');
            }

            Cache::forever('crm.sources.last', $sources);
            Cache::put('crm.sources', $sources, now()->addHour());
        } catch (Throwable $e) {
            Log::warning('Origens do CRM indisponíveis', ['error' => $e->getMessage()]);

            // Prazo curto: evita insistir num CRM fora e volta logo quando ele voltar
            $sources = Cache::get('crm.sources.last', Lead::SOURCES);
            Cache::put('crm.sources', $sources, now()->addMinutes(5));
        }

        return $sources;
    }
}
