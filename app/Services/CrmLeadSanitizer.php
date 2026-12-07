<?php

namespace App\Services;

use App\Models\Lead;
use App\Support\LeadRules;
use App\Support\Text;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use UnexpectedValueException;

/**
 * O CRM é outra fonte externa: nada dele é gravado sem passar por aqui.
 * Sem id, nome ou e-mail o lead é recusado; o restante é ajustado, para não perder o contato.
 */
class CrmLeadSanitizer
{
    public function sanitize(mixed $item): array
    {
        if (! is_array($item)) {
            throw new UnexpectedValueException('Item do CRM não é um lead.');
        }

        $id = $item['id'] ?? null;

        // Sem id válido, a busca por external_id nulo sobrescreveria um lead cadastrado pela API
        if (! is_int($id) || $id < 1) {
            throw new UnexpectedValueException('Lead sem id válido.');
        }

        $name = $this->singleLine($item['name'] ?? null);
        $email = $this->text($item['email'] ?? null);

        if ($name === null || ! $this->passes($email, LeadRules::EMAIL)) {
            throw new UnexpectedValueException('Lead sem nome ou e-mail válido.');
        }

        $phone = $this->text($item['phone'] ?? null);
        $notes = $this->text(Text::stripMarkup($this->string($item['notes'] ?? null)), true);
        $source = $item['source'] ?? null;
        $status = $item['status'] ?? null;

        if (! in_array($status, Lead::STATUSES, true)) {
            Log::warning('Status desconhecido no CRM, importado como NEW', ['external_id' => $id]);
            $status = 'NEW';
        }

        return [
            'external_id' => $id,
            'name' => $name,
            'email' => $email,
            'phone' => $this->passes($phone, LeadRules::PHONE) ? $phone : null,
            'company' => $this->singleLine($item['company'] ?? null),
            'source' => is_string($source) && preg_match(LeadRules::SOURCE_CODE, $source) ? $source : 'OTHER',
            'status' => $status,
            'notes' => $notes === null ? null : mb_substr($notes, 0, 5000),
            'created_at' => $this->date($item['created_at'] ?? null),
        ];
    }

    private function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function text(mixed $value, bool $multiline = false): ?string
    {
        $value = Text::clean($this->string($value), $multiline);

        return $value === '' ? null : $value;
    }

    private function singleLine(mixed $value): ?string
    {
        $value = str_replace(['<', '>'], '', Text::stripMarkup($this->string($value)));
        $value = mb_substr(ltrim(Text::clean($value), '=+-@ '), 0, 255);

        return $value === '' ? null : $value;
    }

    private function passes(?string $value, array $rules): bool
    {
        return $value !== null && Validator::make(['value' => $value], ['value' => $rules])->passes();
    }

    private function date(mixed $value): ?Carbon
    {
        // Só ISO 8601 com fuso: textos como "tomorrow" seriam interpretados pelo PHP
        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $this->string($value))) {
            return null;
        }

        // O banco guarda a hora no fuso da aplicação; sem converter, a data saía com 3 horas de erro
        return Carbon::parse($value)->setTimezone(config('app.timezone'));
    }
}
