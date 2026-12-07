<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Simula outra requisição gravando entre a conferência e a gravação.
 */
class LeadConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = ['X-Api-Key' => 'test-key'];

    public function test_simultaneous_creation_does_not_duplicate_the_email(): void
    {
        // O concorrente grava depois que a validação já aprovou o e-mail
        Lead::creating(fn () => DB::table('leads')->insert([
            'name' => 'Concorrente', 'email' => 'ANA@example.com', 'source' => 'WEBSITE', 'status' => 'NEW',
        ]));

        $this->postJson('/api/leads', ['name' => 'Ana', 'email' => 'ana@example.com', 'source' => 'WEBSITE'], self::KEY)
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('leads', 1);
    }

    public function test_lead_closed_by_another_request_is_not_reopened(): void
    {
        $lead = Lead::factory()->create(['status' => 'PROPOSAL']);

        // O concorrente fecha o lead logo depois de ele ser lido
        Lead::retrieved(fn (Lead $read) => DB::table('leads')->where('id', $read->id)->update(['status' => 'WON']));

        $this->putJson("/api/leads/{$lead->id}", ['status' => 'CONTACTED'], self::KEY)->assertStatus(400);

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'status' => 'WON']);
    }

    public function test_failed_edit_does_not_leave_the_status_half_saved(): void
    {
        $lead = Lead::factory()->create(['status' => 'NEW']);

        // O e-mail é tomado por outra requisição depois que o status já foi gravado
        Lead::updating(fn () => DB::table('leads')->insert([
            'name' => 'Concorrente', 'email' => 'novo@example.com', 'source' => 'WEBSITE', 'status' => 'NEW',
        ]));

        $this->putJson("/api/leads/{$lead->id}", ['status' => 'CONTACTED', 'email' => 'novo@example.com'], self::KEY)
            ->assertStatus(422);

        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'status' => 'NEW']);
    }
}
