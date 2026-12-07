<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*/sources' => Http::response(['data' => [['code' => 'WEBSITE']]])]);
    }

    public function test_writes_are_refused_when_api_key_is_not_configured()
    {
        $lead = Lead::factory()->create();

        foreach ([null, ''] as $configured) {
            config(['app.api_key' => $configured]);

            $this->deleteJson("/api/leads/{$lead->id}")->assertUnauthorized();
        }

        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
    }

    public function test_writes_are_refused_with_wrong_api_key()
    {
        $lead = Lead::factory()->create();

        $this->deleteJson("/api/leads/{$lead->id}", [], ['X-Api-Key' => 'chave-errada'])
            ->assertUnauthorized();
    }
}
