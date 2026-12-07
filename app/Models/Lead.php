<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Lead extends Model
{
    use HasFactory;

    // Lead removido fica no banco: guarda o histórico e impede que o sync o recrie
    use SoftDeletes;

    const STATUSES = ['NEW', 'CONTACTED', 'QUALIFIED', 'PROPOSAL', 'WON', 'LOST'];

    const CLOSED_STATUSES = ['WON', 'LOST'];

    // Origens do README: usadas só quando o CRM nunca respondeu
    const SOURCES = ['WEBSITE', 'INSTAGRAM', 'FACEBOOK', 'WHATSAPP', 'REFERRAL', 'OTHER'];

    // Só os campos do lead. As colunas de controle (external_id etc.) são gravadas apenas pelo sync.
    protected $fillable = ['name', 'email', 'phone', 'company', 'source', 'status', 'notes'];

    // O JSON bruto do CRM é de uso interno e não sai em nenhuma resposta
    protected $hidden = ['raw_payload', 'deleted_at', 'search_text'];

    protected $casts = [
        'synced_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Lead $lead) {
            $lead->search_text = self::normalizeForSearch("{$lead->name}\n{$lead->email}\n{$lead->company}");
        });
    }

    // O SQLite não ignora acentos: a busca compara versões sem acento e em minúsculas
    public static function normalizeForSearch(string $value): string
    {
        return Str::lower(Str::ascii($value));
    }

    public function scopeSearch(Builder $query, string $term): void
    {
        $term = self::normalizeForSearch($term);

        if ($term === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        // % e _ digitados pelo usuário são texto, não curingas
        $query->whereRaw("search_text LIKE ? ESCAPE '\\'", ['%'.addcslashes($term, '\\%_').'%']);
    }

    public function isClosed()
    {
        return in_array($this->status, self::CLOSED_STATUSES);
    }

    public function setPhoneAttribute($value)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $value);

        $this->attributes['phone'] = $digits === '' ? null : $digits;
    }
}
