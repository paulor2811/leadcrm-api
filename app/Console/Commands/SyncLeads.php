<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\CrmApiClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncLeads extends Command
{
    protected $signature = 'leads:sync';

    protected $description = 'Importa e atualiza os leads a partir da API do CRM';

    public function handle(CrmApiClient $client): int
    {
        $imported = 0;
        $failed = 0;

        try {
            foreach ($client->getLeads() as $item) {
                try {
                    $this->import($item);
                    $imported++;
                } catch (Throwable $e) {
                    // Um lead com problema não pode travar os demais.
                    // O log leva só o id: a mensagem do banco traria dados pessoais.
                    Log::warning('Lead do CRM não importado', [
                        'external_id' => $item['id'] ?? null,
                        'exception' => get_class($e),
                    ]);
                    $failed++;
                }
            }
        } catch (Throwable $e) {
            // O que já foi importado fica; a próxima execução completa o restante
            Log::error('Sincronização de leads interrompida', ['error' => $e->getMessage()]);
            $this->error("Sincronização interrompida após {$imported} leads. Veja o log.");

            return Command::FAILURE;
        }

        $this->info("Leads importados: {$imported}. Com erro: {$failed}.");

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    private function import(array $item): void
    {
        $lead = Lead::withTrashed()->where('external_id', $item['id'])->first() ?? new Lead();

        if ($lead->trashed()) {
            return;
        }

        // forceFill porque o sync é a única origem confiável das colunas de controle
        $lead->forceFill([
            'external_id' => $item['id'],
            'name' => $item['name'],
            'email' => $item['email'],
            'phone' => $item['phone'],
            'company' => $item['company'],
            'source' => $item['source'],
            'created_at' => $item['created_at'],
            'raw_payload' => json_encode($item),
            'synced_at' => now(),
        ]);

        // Depois da importação, status e observações ficam por conta do time comercial
        if (! $lead->exists) {
            $lead->status = $item['status'];
            $lead->notes = $item['notes'];
        }

        $lead->save();
    }
}
