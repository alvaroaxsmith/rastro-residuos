<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\IssueTokenRequest;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Emite e revoga tokens do Sanctum. Autenticação é responsabilidade da camada
 * de entrega, não regra de negócio: por isso não passa por um caso de uso
 * (ADR 0005).
 */
final class AuthTokenController
{
    public function store(IssueTokenRequest $request): JsonResponse
    {
        $user = UserModel::query()->where('email', $request->string('email')->toString())->first();

        if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            // Mesma mensagem para e-mail e senha: não revela se o e-mail existe.
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $minutes = config('sanctum.expiration');
        $expiresAt = is_numeric($minutes) ? now()->addMinutes((int) $minutes) : null;
        $token = $user->createToken($request->string('device_name')->toString(), ['*'], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt?->toAtomString(),
        ], 201);
    }

    public function destroy(Request $request): Response
    {
        /** @var UserModel $user */
        $user = $request->user();
        $user->currentAccessToken()->delete();

        return response()->noContent();
    }
}
