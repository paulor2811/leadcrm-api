<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A validação sozinha não impede duas requisições simultâneas de gravar o mesmo e-mail.
        // Vale só para leads criados pela API: o CRM pode ter e-mails repetidos e nenhum lead pode ser perdido.
        DB::statement('CREATE UNIQUE INDEX leads_manual_email_unique ON leads (lower(email)) WHERE external_id IS NULL AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX leads_manual_email_unique');
    }
};
