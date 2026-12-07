<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        'Referrer-Policy' => 'no-referrer',
        // As respostas têm dados pessoais: nada de guardar em cache
        'Cache-Control' => 'no-store, private',
    ];

    public function handle(Request $request, Closure $next)
    {
        // A API sempre responde JSON, inclusive em erros anteriores à rota (405, manutenção).
        // Sem isto, a falta do header Accept resultava em página HTML ou redirecionamento.
        if ($request->is('api', 'api/*')) {
            $request->headers->set('Accept', 'application/json');
        }

        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
