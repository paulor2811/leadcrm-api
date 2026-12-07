<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrmDataTest extends TestCase
{
    use RefreshDatabase;

    private function crmLead(array $overrides = []): array
    {
        return array_merge([
            'id' => 1, 'name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '11999998888', 'company' => null,
            'source' => 'WEBSITE', 'status' => 'NEW', 'notes' => null, 'created_at' => '2026-05-10T14:00:00Z',
        ], $overrides);
    }

    private function crmReturns(array ...$leads): void
    {
        Http::fake(['*' => Http::response(['data' => $leads])]);
    }

    public function test_dates_keep_the_same_instant_as_the_crm()
    {
        $this->crmReturns($this->crmLead());

        $this->artisan('leads:sync')->assertExitCode(0);

        $this->assertSame('2026-05-10T14:00:00.000000Z', Lead::first()->created_at->toJSON());
    }

    public function unusableLeads(): array
    {
        return [
            'sem id' => [['id' => null]],
            'id texto' => [['id' => 'abc']],
            'id negativo' => [['id' => -1]],
            'nome vazio' => [['name' => '']],
            'nome só com marcação' => [['name' => '<script></script>']],
            'nome em lista' => [['name' => ['a']]],
            'e-mail inválido' => [['email' => 'nao-e-email']],
        ];
    }

    /** @dataProvider unusableLeads */
    public function test_unusable_lead_is_rejected_and_touches_nothing(array $problem)
    {
        $manual = Lead::factory()->create(['name' => 'Cadastro manual']);
        $this->crmReturns($this->crmLead($problem));

        $this->artisan('leads:sync')->assertExitCode(1);

        $this->assertDatabaseCount('leads', 1);
        $this->assertSame('Cadastro manual', $manual->fresh()->name);
    }

    public function test_dirty_optional_fields_are_cleaned_instead_of_losing_the_lead()
    {
        $this->crmReturns($this->crmLead([
            'name' => '<b>Ana</b> Maria<script>alert(1)</script>',
            'phone' => 'ligar depois',
            'company' => str_repeat('a', 400),
            'source' => '<x>',
            'status' => 'GANHO',
            'notes' => 'Cliente <img src=x onerror=alert(1)> antigo',
            'created_at' => 'tomorrow',
        ]));

        $this->artisan('leads:sync')->assertExitCode(0);

        $lead = Lead::first();
        $this->assertSame('Ana Maria', $lead->name);
        $this->assertNull($lead->phone);
        $this->assertSame(255, strlen($lead->company));
        $this->assertSame('OTHER', $lead->source);
        $this->assertSame('NEW', $lead->status);
        $this->assertSame('Cliente  antigo', $lead->notes);
        $this->assertTrue($lead->created_at->isToday());
    }

    public function test_updated_at_only_changes_when_the_data_changes()
    {
        Http::fake(['*' => Http::sequence()
            ->push(['data' => [$this->crmLead()]])
            ->push(['data' => [$this->crmLead()]])
            ->push(['data' => [$this->crmLead(['company' => 'Nova'])]]),
        ]);
        $this->artisan('leads:sync');
        $first = Lead::first()->updated_at;

        $this->travel(1)->hours();
        $this->artisan('leads:sync');
        $this->assertEquals($first, Lead::first()->updated_at);

        $this->artisan('leads:sync');
        $this->assertTrue(Lead::first()->updated_at->gt($first));
    }

    public function test_empty_page_ends_the_sync()
    {
        Http::fake(['*' => Http::response(['data' => [], 'meta' => ['last_page' => 500]])]);

        $this->artisan('leads:sync')->assertExitCode(0);

        Http::assertSentCount(1);
    }
}
