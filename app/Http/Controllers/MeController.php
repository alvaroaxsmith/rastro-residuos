<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Shared\NotFoundException;
use App\Domain\Partner\PartnerRepository;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Resources\PartnerResource;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MeController
{
    public function show(Request $request, PartnerRepository $partners): JsonResponse
    {
        /** @var UserModel $user */
        $user = $request->user();
        $company = $partners->findById($user->partner_id)
            ?? throw NotFoundException::resource('Empresa', $user->partner_id);

        return response()->json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'company' => PartnerResource::make($company)->resolve(),
        ]]);
    }

    /** Troca a senha e revoga os outros tokens do usuário; o atual continua válido. */
    public function updatePassword(UpdatePasswordRequest $request): Response
    {
        /** @var UserModel $user */
        $user = $request->user();
        $user->update(['password' => $request->string('password')->toString()]);

        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();

        return response()->noContent();
    }
}
