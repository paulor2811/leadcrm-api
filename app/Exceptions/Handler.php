<?php

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        // Resposta única para rota inexistente, sem revelar classes ou arquivos
        $this->renderable(function (NotFoundHttpException $e) {
            return response()->json(['message' => 'Recurso não encontrado'], 404);
        });

        // E-mail gravado por outra requisição depois da validação: responde como a validação responderia
        $this->renderable(function (QueryException $e) {
            if (str_contains($e->getMessage(), 'leads_manual_email_unique')) {
                $message = __('validation.unique', ['attribute' => 'email']);

                return response()->json(['message' => $message, 'errors' => ['email' => [$message]]], 422);
            }
        });

        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
