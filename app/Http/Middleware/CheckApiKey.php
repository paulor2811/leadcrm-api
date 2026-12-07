<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckApiKey
{
    public function handle(Request $request, Closure $next)
    {
        $expected = (string) config('app.api_key');

        // Sem chave configurada, nenhuma escrita passa. hash_equals evita ataque de tempo.
        if ($expected === '' || ! hash_equals($expected, (string) $request->header('X-Api-Key'))) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
