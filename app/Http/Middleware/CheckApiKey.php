<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CheckApiKey
{
    public function handle(Request $request, Closure $next)
    {
        $expected = (string) config('app.api_key');

        // Sem chave configurada, nenhuma escrita passa. hash_equals evita ataque de tempo.
        if ($expected === '' || ! hash_equals($expected, (string) $request->header('X-Api-Key'))) {
            Log::warning('Escrita recusada: chave ausente ou inválida', [
                'ip' => $request->ip(), 'method' => $request->method(), 'path' => $request->path(),
            ]);

            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
