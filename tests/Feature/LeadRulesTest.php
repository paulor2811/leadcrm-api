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
