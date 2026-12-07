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

    public function test_finished_lead_accepts_notes_but_not_a_new_status()
    {
        $lead = Lead::factory()->create(['status' => 'WON']);

        $this->putJson("/api/leads/{$lead->id}", ['notes' => 'Contrato assinado'])->assertOk();
        $this->putJson("/api/leads/{$lead->id}", ['status' => 'WON'])->assertOk();
        $this->putJson("/api/leads/{$lead->id}", ['status' => 'NEW'])->assertStatus(400);

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'status' => 'WON', 'notes' => 'Contrato assinado']);
    }

    public function test_update_accepts_the_lead_own_email_but_not_another()
    {
        $lead = Lead::factory()->create();
        $other = Lead::factory()->create();

        $this->putJson("/api/leads/{$lead->id}", ['email' => $lead->email])->assertOk();
        $this->putJson("/api/leads/{$lead->id}", ['email' => $other->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    private function newLead(string $email, string $source = 'WEBSITE'): array
    {
        return ['name' => 'Ana', 'email' => $email, 'source' => $source];
    }

    public function test_lead_can_be_created_while_the_crm_is_down()
    {
        Http::fake(['*' => Http::response(['error' => 'internal_error'], 500)]);

        $this->postJson('/api/leads', $this->newLead('a@example.com'))->assertCreated();
        $this->postJson('/api/leads', $this->newLead('b@example.com', 'TELEGRAM'))->assertUnprocessable();
    }

    public function test_sources_are_cached_and_the_last_known_list_survives_an_outage()
    {
        Http::fake(['*' => Http::sequence()
            ->push(['data' => [['code' => 'EVENTO']]])
            ->push(['error' => 'internal_error'], 500),
        ]);

        $this->postJson('/api/leads', $this->newLead('a@example.com', 'EVENTO'))->assertCreated();
        $this->postJson('/api/leads', $this->newLead('b@example.com', 'EVENTO'))->assertCreated();
        Http::assertSentCount(1);

        // Passado o prazo do cache com o CRM fora, vale a última lista recebida
        $this->travel(2)->hours();
        $this->postJson('/api/leads', $this->newLead('c@example.com', 'EVENTO'))->assertCreated();
    }

    public function test_update_refuses_unknown_source_but_keeps_the_current_one()
    {
        Http::fake(['*' => Http::response(['data' => [['code' => 'WEBSITE']]])]);
        $lead = Lead::factory()->create(['source' => 'OTHER']);

        $this->putJson("/api/leads/{$lead->id}", ['source' => 'TELEGRAM'])->assertUnprocessable();
        // Origem que saiu do cadastro não pode travar a edição de quem já a tem
        $this->putJson("/api/leads/{$lead->id}", ['source' => 'OTHER'])->assertOk();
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
