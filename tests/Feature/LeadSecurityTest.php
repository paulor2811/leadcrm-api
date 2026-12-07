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

    public function test_internal_columns_cannot_be_set_through_the_api()
    {
        $this->withHeader('X-Api-Key', 'test-key');
        $forged = ['external_id' => 999, 'raw_payload' => 'x', 'synced_at' => '2020-01-01', 'created_at' => '2020-01-01'];

        $this->postJson('/api/leads', [
            'name' => 'Ana', 'email' => 'ana@example.com', 'source' => 'WEBSITE',
        ] + $forged)->assertCreated();

        $lead = Lead::firstWhere('email', 'ana@example.com');
        $this->putJson("/api/leads/{$lead->id}", ['name' => 'Ana Maria'] + $forged)->assertOk();

        $lead->refresh();
        $this->assertSame('Ana Maria', $lead->name);
        $this->assertNull($lead->external_id);
        $this->assertNull($lead->raw_payload);
        $this->assertNull($lead->synced_at);
        $this->assertNotSame(2020, $lead->created_at->year);
    }

    public function test_status_outside_the_funnel_is_refused_on_create()
    {
        $this->withHeader('X-Api-Key', 'test-key');

        $this->postJson('/api/leads', [
            'name' => 'Ana', 'email' => 'ana@example.com', 'source' => 'WEBSITE', 'status' => 'GANHO',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_status_defaults_to_new()
    {
        $this->withHeader('X-Api-Key', 'test-key');

        // Omitido ou vazio: o README manda assumir NEW
        foreach (['a@example.com' => [], 'b@example.com' => ['status' => '']] as $email => $status) {
            $this->postJson('/api/leads', ['name' => 'Ana', 'email' => $email, 'source' => 'WEBSITE'] + $status)
                ->assertCreated()
                ->assertJsonPath('status', 'NEW');
        }
    }

    public function test_raw_crm_payload_is_never_exposed()
    {
        $this->withHeader('X-Api-Key', 'test-key');
        $lead = Lead::factory()->create();
        $lead->forceFill(['raw_payload' => '{"segredo":1}'])->save();

        $this->getJson('/api/leads')->assertOk()->assertJsonMissingPath('data.0.raw_payload');
        $this->getJson("/api/leads/{$lead->id}")->assertOk()->assertJsonMissingPath('data.raw_payload');
        $this->putJson("/api/leads/{$lead->id}", ['notes' => 'ok'])->assertOk()->assertJsonMissingPath('raw_payload');
    }

    public function test_writes_are_refused_with_wrong_api_key()
    {
        $lead = Lead::factory()->create();

        $this->deleteJson("/api/leads/{$lead->id}", [], ['X-Api-Key' => 'chave-errada'])
            ->assertUnauthorized();
    }
}
