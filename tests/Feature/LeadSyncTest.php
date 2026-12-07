<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadSyncTest extends TestCase
{
    use RefreshDatabase;

    private function crmLead(int $id, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'name' => "Lead {$id}",
            'email' => "lead{$id}@example.com",
            'phone' => null,
            'company' => null,
            'source' => 'WEBSITE',
            'status' => 'NEW',
            'notes' => null,
            'created_at' => '2026-05-10T14:00:00Z',
        ], $overrides);
    }

    public function test_imports_every_page()
    {
        Http::fake(fn ($request) => Http::response([
            'data' => [$this->crmLead((int) ($request['page'] ?? 1))],
            'meta' => ['last_page' => 3],
        ]));

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertDatabaseCount('leads', 3);
    }
}
