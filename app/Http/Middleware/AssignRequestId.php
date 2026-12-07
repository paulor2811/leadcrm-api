<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Identifica cada requisição para ligar a resposta recebida pelo cliente às linhas do log.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next)
    {
        // Gerado aqui: um valor vindo do cliente poderia forjar linhas do log
        $id = (string) Str::uuid();

        Log::withContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
