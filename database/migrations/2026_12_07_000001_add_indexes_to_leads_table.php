<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Duplicatas existentes precisam de decisão humana: a migration não apaga dados
        $duplicated = DB::table('leads')
            ->whereNotNull('external_id')
            ->groupBy('external_id')
            ->havingRaw('count(*) > 1')
            ->pluck('external_id');

        if ($duplicated->isNotEmpty()) {
            throw new RuntimeException('Resolva os external_id duplicados antes de migrar: '.$duplicated->implode(', '));
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->unique('external_id');
            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropUnique(['external_id']);
            $table->dropIndex(['source']);
        });
    }
};
