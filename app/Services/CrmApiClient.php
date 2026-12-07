<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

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
                ->get(config('services.crm_api.url') . '/leads', [
                    'page' => $page,
                    'per_page' => 100,
                ]);

            if ($response->failed()) {
                return;
            }

            foreach ($response->json('data') as $lead) {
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
