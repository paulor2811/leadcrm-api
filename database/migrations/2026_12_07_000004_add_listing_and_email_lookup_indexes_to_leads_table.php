<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A listagem sempre ordena por data de criação
        Schema::table('leads', function (Blueprint $table) {
            $table->index('created_at');
        });

        // Usado na conferência de e-mail repetido, que ignora maiúsculas
        DB::statement('CREATE INDEX leads_lower_email_index ON leads (lower(email)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX leads_lower_email_index');

        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
