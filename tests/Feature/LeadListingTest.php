<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LeadListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_pagination_parameters_the_response_is_unchanged()
    {
        Lead::factory()->count(60)->create();

        $response = $this->getJson('/api/leads')->assertOk()->assertJsonCount(60, 'data');

        $this->assertSame(['data', 'total', 'summary'], array_keys($response->json()));
    }

    public function test_paginated_response_keeps_the_overall_total()
    {
        Lead::factory()->count(5)->create(['status' => 'NEW']);

        $this->getJson('/api/leads?page=3&per_page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('total', 5)
            ->assertJsonPath('summary.NEW', 5)
            ->assertJsonPath('meta', ['current_page' => 3, 'per_page' => 2, 'last_page' => 3, 'total' => 5]);
    }

    public function test_page_size_is_limited()
    {
        $this->getJson('/api/leads?per_page=1000')->assertUnprocessable();
        $this->getJson('/api/leads?page=0')->assertUnprocessable();
    }

    public function test_summary_counts_every_status_with_a_single_query()
    {
        Lead::factory()->count(2)->create(['status' => 'WON']);
        Lead::factory()->create(['status' => 'NEW'])->delete();

        DB::enableQueryLog();

        $this->getJson('/api/leads')->assertJsonPath('summary', [
            'NEW' => 0, 'CONTACTED' => 0, 'QUALIFIED' => 0, 'PROPOSAL' => 0, 'WON' => 2, 'LOST' => 0,
        ]);

        // Uma consulta para a lista e uma para o resumo
        $this->assertCount(2, DB::getQueryLog());
    }
}
