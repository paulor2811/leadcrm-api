<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // O código antigo gravava "" onde o dado não foi informado. DB::table não mexe em updated_at.
        foreach (['phone', 'company', 'notes'] as $column) {
            DB::table('leads')->whereRaw("trim({$column}) = ''")->update([$column => null]);
        }
    }

    public function down(): void
    {
        // Sem volta: "" e nulo significavam a mesma coisa
    }
};
