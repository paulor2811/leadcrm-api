<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HttpHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function raw(string $method, string $uri, string $body)
    {
        return $this->call($method, $uri, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => strlen($body),
            'HTTP_X_API_KEY' => 'test-key',
        ], $body);
    }

    public function test_responses_carry_security_headers()
    {
        foreach ([$this->getJson('/api/leads'), $this->getJson('/api/leads/999')] as $response) {
            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_broken_or_non_object_json_is_refused()
    {
        $lead = Lead::factory()->create();

        $this->raw('PUT', "/api/leads/{$lead->id}", '{"name":')->assertStatus(400);
        $this->raw('PUT', "/api/leads/{$lead->id}", '"texto"')->assertStatus(400);
    }

    public function test_oversized_body_is_refused()
    {
        $this->raw('POST', '/api/leads', json_encode(['notes' => str_repeat('a', 70000)]))->assertStatus(413);
    }

    public function test_api_always_answers_json()
    {
        $this->post('/api/leads', ['name' => ''], ['X-Api-Key' => 'test-key'])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_not_found_does_not_reveal_internals()
    {
        $headers = ['X-Api-Key' => 'test-key'];

        foreach (['999', 'abc', '1abc'] as $id) {
            $response = $this->deleteJson("/api/leads/{$id}", [], $headers)->assertNotFound();
            $this->assertStringNotContainsString('App', $response->getContent());
        }
    }

    public function test_unused_web_routes_are_gone()
    {
        $this->get('/')->assertNotFound();
        $this->get('/sanctum/csrf-cookie')->assertNotFound();
    }

    public function test_cors_can_be_restricted()
    {
        config(['cors.allowed_origins' => ['https://dashboard.test']]);

        $response = $this->getJson('/api/leads', ['Origin' => 'https://mal.test']);

        $this->assertNotContains($response->headers->get('Access-Control-Allow-Origin'), ['*', 'https://mal.test']);
    }

    public function test_method_not_allowed_answers_json_without_internal_details(): void
    {
        // Sem o header Accept, e com debug desligado como em produção
        config(['app.debug' => false]);
        $response = $this->call('PATCH', '/api/leads');

        $response->assertStatus(405);
        $response->assertJsonStructure(['message']);
        $response->assertJsonMissingPath('exception')->assertJsonMissingPath('file');
    }
}
