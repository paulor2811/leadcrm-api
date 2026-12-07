<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    use HasFactory;

    const STATUSES = ['NEW', 'CONTACTED', 'QUALIFIED', 'PROPOSAL', 'WON', 'LOST'];

    // Só os campos do lead. As colunas de controle (external_id etc.) são gravadas apenas pelo sync.
    protected $fillable = ['name', 'email', 'phone', 'company', 'source', 'status', 'notes'];

    protected $casts = [
        'synced_at' => 'datetime',
    ];

    public function isClosed()
    {
        return in_array($this->status, ['WON', 'LOST']);
    }

    public function setPhoneAttribute($value)
    {
        $this->attributes['phone'] = preg_replace('/[^0-9]/', '', $value);
    }
}
