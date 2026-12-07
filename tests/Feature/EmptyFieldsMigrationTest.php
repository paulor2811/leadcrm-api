<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmptyFieldsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_empty_texts_become_null_without_touching_other_data(): void
    {
        $old = Lead::factory()->create(['updated_at' => '2025-01-01 00:00:00']);
        $filled = Lead::factory()->create(['phone' => '43999990000']);
        DB::table('leads')->where('id', $old->id)->update(['phone' => '', 'company' => '  ', 'notes' => '']);

        (require database_path('migrations/2026_12_07_000005_normalize_empty_lead_fields.php'))->up();

        $this->assertDatabaseHas('leads', [
            'id' => $old->id, 'phone' => null, 'company' => null, 'notes' => null, 'updated_at' => '2025-01-01 00:00:00',
        ]);
        $this->assertDatabaseHas('leads', ['id' => $filled->id, 'phone' => '43999990000']);
    }
}
