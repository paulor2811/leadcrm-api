<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use HasFactory;

    // Lead removido fica no banco: guarda o histórico e impede que o sync o recrie
    use SoftDeletes;

    const STATUSES = ['NEW', 'CONTACTED', 'QUALIFIED', 'PROPOSAL', 'WON', 'LOST'];

    // Origens do README: usadas só quando o CRM nunca respondeu
    const SOURCES = ['WEBSITE', 'INSTAGRAM', 'FACEBOOK', 'WHATSAPP', 'REFERRAL', 'OTHER'];

    // Só os campos do lead. As colunas de controle (external_id etc.) são gravadas apenas pelo sync.
    protected $fillable = ['name', 'email', 'phone', 'company', 'source', 'status', 'notes'];

    // O JSON bruto do CRM é de uso interno e não sai em nenhuma resposta
    protected $hidden = ['raw_payload', 'deleted_at'];

    protected $casts = [
        'synced_at' => 'datetime',
    ];

    public function isClosed()
    {
        return in_array($this->status, ['WON', 'LOST']);
    }

    public function setPhoneAttribute($value)
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $value);

        $this->attributes['phone'] = $digits === '' ? null : $digits;
    }
}
