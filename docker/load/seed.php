<?php

// Leads fictícios para o teste de carga. Roda só no banco de carga.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$missing = 5000 - App\Models\Lead::count();

if ($missing > 0) {
    Illuminate\Support\Facades\DB::transaction(fn () => App\Models\Lead::factory()->count($missing)->create());
}
