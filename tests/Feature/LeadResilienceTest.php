<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class LeadResilienceTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = ['X-Api-Key' => 'test-key'];

    public function test_sync_waits_and_retries_when_the_crm_limits_the_rate(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 429)->push($this->page(1, 1))]);

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertSame(1, Lead::count());
    }

    public function test_sync_skips_a_broken_page_and_imports_the_following_ones(): void
    {
        Log::spy();
        Http::fake(['*' => Http::sequence()
            ->push($this->page(1, 3))
            ->push([], 500)->push([], 500)->push([], 500)
            ->push($this->page(3, 3))]);

        $this->artisan('leads:sync')->assertExitCode(1);

        $this->assertEqualsCanonicalizing([1, 3], Lead::pluck('external_id')->all());
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => ($context['page'] ?? null) === 2)->once();
    }

    public function test_sync_gives_up_after_three_broken_pages_in_a_row(): void
    {
        Http::fake(['*' => Http::sequence()->push($this->page(1, 50))->whenEmpty(Http::response([], 500))]);

        $this->artisan('leads:sync')->assertExitCode(1);

        // 1 página boa e 3 páginas com 3 tentativas cada
        Http::assertSentCount(10);
    }

    public function test_every_response_carries_a_request_id_chosen_by_the_server(): void
    {
        $response = $this->getJson('/api/leads', ['X-Request-Id' => 'forjado']);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $response->headers->get('X-Request-Id'));
    }

    public function test_refused_key_is_logged_without_the_key(): void
    {
        Log::spy();

        $this->deleteJson('/api/leads/1', [], ['X-Api-Key' => 'tentativa'])->assertStatus(401);

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context) => ! str_contains($message.json_encode($context), 'tentativa'))
            ->once();
    }

    public function test_writes_are_logged_by_id_without_personal_data(): void
    {
        Log::spy();

        $id = $this->postJson('/api/leads', ['name' => 'Ana', 'email' => 'ana@example.com', 'source' => 'WEBSITE'], self::KEY)
            ->json('id');
        $this->deleteJson("/api/leads/{$id}", [], self::KEY)->assertOk();

        foreach (['Lead criado', 'Lead removido'] as $expected) {
            Log::shouldHaveReceived('info')->with($expected, ['lead_id' => $id])->once();
        }
    }

    private function page(int $id, int $lastPage): array
    {
        return [
            'data' => [['id' => $id, 'name' => "Lead {$id}", 'email' => "lead{$id}@example.com", 'source' => 'WEBSITE', 'status' => 'NEW']],
            'meta' => ['last_page' => $lastPage],
        ];
    }
}
