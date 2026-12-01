<?php

declare(strict_types=1);

use App\Application\Shared\NotFoundException;
use App\Domain\Manifest\InvalidTransitionException;
use App\Domain\Shared\DomainRuleViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Erros de domínio viram respostas HTTP previsíveis.
        // A ordem importa: a exceção mais específica primeiro.
        $exceptions->render(fn (InvalidTransitionException $e) => response()->json(['message' => $e->getMessage()], 409));
        $exceptions->render(fn (DomainRuleViolationException $e) => response()->json(['message' => $e->getMessage()], 422));
        $exceptions->render(fn (NotFoundException $e) => response()->json(['message' => $e->getMessage()], 404));
    })->create();
