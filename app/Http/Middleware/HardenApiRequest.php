<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class HardenApiRequest
{
    // Folga sobre o maior lead válido (5 mil caracteres de observação)
    private const MAX_BODY_BYTES = 65536;

    public function handle(Request $request, Closure $next)
    {
        $body = $request->getContent();

        if (strlen($body) > self::MAX_BODY_BYTES) {
            return response()->json(['message' => 'Corpo da requisição grande demais'], 413);
        }

        if ($body === '' || ! in_array($request->method(), ['POST', 'PUT'], true)) {
            return $next($request);
        }

        if ($request->isJson()) {
            $json = json_decode($body);

            // Sem isto, um JSON quebrado era ignorado e a edição respondia 200 sem salvar nada.
            // [] é aceito: é como um objeto vazio é enviado por muitos clientes.
            if (! is_object($json) && $json !== []) {
                return response()->json(['message' => 'JSON inválido'], 400);
            }
        } elseif ($request->getContentType() !== 'form' && ! str_starts_with((string) $request->header('Content-Type'), 'multipart/form-data')) {
            return response()->json(['message' => 'Content-Type não suportado'], 415);
        }

        return $next($request);
    }
}
