<?php

declare(strict_types=1);

use App\Application\Shared\NotFoundException;
use App\Domain\Manifest\InvalidTransitionException;
use App\Domain\Manifest\ManifestChangedConcurrentlyException;
use App\Domain\Shared\ActionNotAllowedException;
use App\Domain\Shared\DomainRuleViolationException;
use App\Domain\Vehicle\PlateAlreadyActiveException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*'));

        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Não autenticado.'], 401)
            : null);

        $exceptions->render(fn (ActionNotAllowedException $e) => response()->json(['message' => $e->getMessage()], 403));
        $exceptions->render(fn (ManifestChangedConcurrentlyException $e) => response()->json(['message' => $e->getMessage()], 409));
        $exceptions->render(fn (PlateAlreadyActiveException $e) => response()->json(['message' => $e->getMessage()], 409));
        $exceptions->render(fn (InvalidTransitionException $e) => response()->json(['message' => $e->getMessage()], 409));
        $exceptions->render(fn (DomainRuleViolationException $e) => response()->json(['message' => $e->getMessage()], 422));
        $exceptions->render(fn (NotFoundException $e) => response()->json(['message' => $e->getMessage()], 404));
    })->create();
