<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\CrmApiClient;
use App\Services\CrmLeadSanitizer;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Throwable;

class SyncLeads extends Command
{
    private const BATCH = 100;

    protected $signature = 'leads:sync';

    protected $description = 'Importa e atualiza os leads a partir da API do CRM';

    public function handle(CrmApiClient $client, CrmLeadSanitizer $sanitizer): int
    {
        $imported = 0;
        $failed = 0;
        $brokenPages = 0;
        $start = microtime(true);

        // Todas as linhas desta execução ficam ligadas pelo mesmo identificador
        Log::withContext(['sync_id' => (string) Str::uuid()]);
        Log::info('Sincronização de leads iniciada');

        $onPageError = function (int $page, Throwable $e) use (&$brokenPages) {
            $brokenPages++;
            Log::error('Página do CRM não importada', ['page' => $page, 'exception' => get_class($e)]);
        };

        try {
            // Em lotes: uma busca por lote em vez de uma por lead
            foreach (LazyCollection::make(fn () => yield from $client->getLeads($onPageError))->chunk(self::BATCH) as $items) {
                $existing = Lead::withTrashed()
                    ->whereIn('external_id', $items->pluck('id')->filter(fn ($id) => is_int($id))->all())
                    ->get()
                    ->keyBy('external_id');

                // A transação só agrupa as gravações do lote; um lead com erro não desfaz os outros
                DB::transaction(function () use ($items, $existing, $sanitizer, &$imported, &$failed) {
                    foreach ($items as $item) {
                        try {
                            $this->import($sanitizer->sanitize($item), json_encode($item), $existing);
                            $imported++;
                        } catch (Throwable $e) {
                            // O log leva só o id: a mensagem do banco traria dados pessoais
                            Log::warning('Lead do CRM não importado', [
                                'external_id' => is_array($item) && is_int($item['id'] ?? null) ? $item['id'] : null,
                                'exception' => get_class($e),
                            ]);
                            $failed++;
                        }
                    }
                });
            }
        } catch (Throwable $e) {
            // O que já foi importado fica; a próxima execução completa o restante
            Log::error('Sincronização de leads interrompida', ['error' => $e->getMessage()]);
            $this->error("Sincronização interrompida após {$imported} leads. Veja o log.");

            return Command::FAILURE;
        }

        Log::info('Sincronização de leads concluída', [
            'imported' => $imported,
            'failed' => $failed,
            'broken_pages' => $brokenPages,
            'seconds' => round(microtime(true) - $start, 1),
        ]);

        $this->info("Leads importados: {$imported}. Com erro: {$failed}.");

        if ($brokenPages > 0) {
            $this->error("Páginas do CRM não importadas: {$brokenPages}. Veja o log.");
        }

        return $failed === 0 && $brokenPages === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param  Collection<int|string, Lead>  $existing  leads já gravados, indexados por external_id
     */
    private function import(array $data, string $payload, Collection $existing): void
    {
        $lead = $existing->get($data['external_id']) ?? new Lead();

        if ($lead->trashed()) {
            return;
        }

        $fields = Arr::only($data, ['external_id', 'name', 'email', 'phone', 'company', 'source']);

        // Data ausente ou ilegível: mantém a atual (ou o momento da importação, se for novo)
        if ($data['created_at']) {
            $fields['created_at'] = $data['created_at'];
        }

        // forceFill porque o sync é a única origem confiável das colunas de controle
        $lead->forceFill($fields + ['raw_payload' => $payload]);

        // Depois da importação, status e observações ficam por conta do time comercial
        if (! $lead->exists) {
            $lead->status = $data['status'];
            $lead->notes = $data['notes'];
        }

        // updated_at só muda quando algum dado muda de fato
        if ($lead->exists && ! $lead->isDirty()) {
            $lead->timestamps = false;
        }

        $lead->synced_at = now();
        $lead->save();

        // O CRM pode repetir o mesmo id dentro do lote
        $existing->put($data['external_id'], $lead);
    }
}
