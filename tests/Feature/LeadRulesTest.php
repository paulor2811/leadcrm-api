<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('X-Api-Key', 'test-key');
    }

    public function test_search_respects_the_other_filters()
    {
        $wanted = Lead::factory()->create(['name' => 'Ana Silva', 'status' => 'QUALIFIED', 'source' => 'INSTAGRAM']);
        Lead::factory()->create(['company' => 'Silva Ltda', 'status' => 'NEW', 'source' => 'INSTAGRAM']);
        Lead::factory()->create(['email' => 'silva@example.com', 'status' => 'QUALIFIED', 'source' => 'WEBSITE']);

        $this->getJson('/api/leads?status=QUALIFIED&source=INSTAGRAM&search=silva')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wanted->id);
    }

    public function test_search_with_a_list_is_refused_instead_of_crashing()
    {
        $this->getJson('/api/leads?search[]=a')->assertUnprocessable();
    }
}
