<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class LeadPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_looks_up_existing_leads_once_per_batch_not_once_per_lead(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->page(range(1, 100)))
            ->push($this->page(range(101, 150)))]);

        DB::enableQueryLog();
        $this->artisan('leads:sync')->assertExitCode(0);

        $selects = collect(DB::getQueryLog())->filter(fn ($query) => str_starts_with($query['query'], 'select'));

        $this->assertCount(2, $selects);
        $this->assertSame(150, Lead::count());
    }

    public function test_repeated_id_in_the_same_batch_does_not_fail(): void
    {
        Http::fake(['*' => Http::response($this->page([7, 7], 1))]);

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertSame(1, Lead::count());
    }

    public function test_large_full_listing_is_streamed_with_the_same_format(): void
    {
        Lead::factory()->count(1001)->create(['status' => 'NEW']);

        $response = $this->get('/api/leads')->assertOk();

        $this->assertInstanceOf(StreamedResponse::class, $response->baseResponse);

        $body = json_decode($response->streamedContent(), true);

        $this->assertCount(1001, $body['data']);
        $this->assertSame(1001, $body['total']);
        $this->assertSame(1001, $body['summary']['NEW']);
        $this->assertArrayNotHasKey('raw_payload', $body['data'][0]);
        $this->assertArrayNotHasKey('search_text', $body['data'][0]);
    }

    private function page(array $ids, int $lastPage = 2): array
    {
        return [
            'data' => array_map(fn ($id) => [
                'id' => $id,
                'name' => "Lead {$id}",
                'email' => "lead{$id}@example.com",
                'source' => 'WEBSITE',
                'status' => 'NEW',
            ], $ids),
            'meta' => ['last_page' => $lastPage],
        ];
    }
}
