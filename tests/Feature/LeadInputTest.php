<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadInputTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(['data' => [['code' => 'WEBSITE']]])]);
        $this->withHeader('X-Api-Key', 'test-key');
    }

    public function hostileValues(): array
    {
        return [
            'script no nome' => ['name', '<script>alert(1)</script>'],
            'imagem com onerror' => ['name', '<img src=x onerror=alert(1)>'],
            'sinal de maior no nome' => ['name', 'Ana">'],
            'fórmula de planilha' => ['name', '=HYPERLINK("http://mal.test")'],
            'tag na empresa' => ['company', '<iframe src=//mal.test>'],
            'tag nas observações' => ['notes', 'ok </textarea><svg/onload=alert(1)>'],
            'comentário HTML' => ['notes', '<!-- x -->'],
            'e-mail com marcação' => ['email', '"<script>"@example.com'],
            'e-mail sem domínio' => ['email', 'a@b'],
            'e-mail gigante' => ['email', str_repeat('a', 250).'@example.com'],
            'telefone com letras' => ['phone', 'abc'],
            'telefone curto' => ['phone', '123'],
            'telefone longo na edição' => ['phone', str_repeat('9', 25)],
            'empresa longa' => ['company', str_repeat('a', 256)],
            'observações gigantes' => ['notes', str_repeat('a', 5001)],
        ];
    }

    /** @dataProvider hostileValues */
    public function test_hostile_input_is_refused_on_create_and_update(string $field, string $value)
    {
        $lead = Lead::factory()->create(['status' => 'NEW']);
        $before = $lead->fresh()->getAttributes();

        $this->postJson('/api/leads', array_merge(['name' => 'Ana', 'email' => 'ana@example.com', 'source' => 'WEBSITE'], [$field => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->putJson("/api/leads/{$lead->id}", [$field => $value])
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame($before, $lead->fresh()->getAttributes());
        $this->assertDatabaseCount('leads', 1);
    }

    public function test_legitimate_text_is_accepted()
    {
        $this->postJson('/api/leads', [
            'name' => "Joana D'Ávila & Filhos",
            'email' => "joana.o'neil+crm@example.com.br",
            'phone' => '+55 (43) 91234-5678',
            'company' => 'Pão & Cia (Matriz) - Londrina/PR',
            'source' => 'WEBSITE',
            'notes' => "Orçamento < 5 mil, retorno > 2 dias.\nDisse: \"ligar amanhã\" <3",
        ])->assertCreated();
    }

    public function test_invisible_characters_are_removed()
    {
        $this->postJson('/api/leads', [
            'name' => "  Ana\u{0000}\u{200B}\u{202E}   Maria  ",
            'email' => "ana\u{200B}@example.com",
            'source' => 'WEBSITE',
        ])->assertCreated()->assertJsonPath('name', 'Ana Maria')->assertJsonPath('email', 'ana@example.com');
    }

    public function test_email_is_unique_ignoring_case()
    {
        Lead::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/leads', ['name' => 'Ana', 'email' => 'ANA@Example.com', 'source' => 'WEBSITE'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_filters_refuse_lists_and_ignore_empty_values()
    {
        Lead::factory()->count(2)->create();

        $this->getJson('/api/leads?status[]=NEW')->assertUnprocessable();
        $this->getJson('/api/leads?source[a]=1')->assertUnprocessable();
        $this->getJson('/api/leads?status=&source=&search=')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_search_ignores_accents_and_case()
    {
        Lead::factory()->create(['name' => 'João Pereira', 'email' => 'jp@example.com', 'company' => 'Ótica Central']);

        foreach (['joao', 'JOÃO', 'otica', 'ótica'] as $term) {
            $this->getJson('/api/leads?search='.urlencode($term))->assertJsonCount(1, 'data');
        }
    }

    public function test_search_treats_wildcards_as_text()
    {
        Lead::factory()->create(['name' => 'Ana']);

        $this->getJson('/api/leads?search=%25')->assertJsonCount(0, 'data');
        $this->getJson('/api/leads?search=_')->assertJsonCount(0, 'data');
    }
}
