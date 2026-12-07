<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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

    public function test_retries_a_temporary_failure()
    {
        Http::fake([
            '*' => Http::sequence()
                ->push(['error' => 'internal_error'], 500)
                ->push(['data' => [$this->crmLead(1)]]),
        ]);

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertDatabaseCount('leads', 1);
    }

    public function test_invalid_token_fails_without_retrying()
    {
        Http::fake(['*' => Http::response(['error' => 'unauthorized'], 401)]);
        Log::spy();

        $this->artisan('leads:sync')->assertExitCode(1);

        Http::assertSentCount(1);
        Log::shouldHaveReceived('error')->once();
    }

    public function test_response_without_lead_list_is_a_failure()
    {
        Http::fake(['*' => Http::response('<html>manutenção</html>', 200)]);

        $this->artisan('leads:sync')->assertExitCode(1);
    }

    public function test_one_bad_lead_does_not_stop_the_others()
    {
        Http::fake(['*' => Http::response([
            'data' => [$this->crmLead(1, ['name' => null]), $this->crmLead(2)],
        ])]);

        $this->artisan('leads:sync')->assertExitCode(1);

        $this->assertDatabaseHas('leads', ['external_id' => 2]);
        $this->assertDatabaseCount('leads', 1);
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
