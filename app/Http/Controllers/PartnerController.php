<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Shared\NotFoundException;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Http\Resources\PartnerResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Diretório de empresas, para o gerador encontrar transportadores e
 * destinadores. O cadastro é feito pelo operador da plataforma com
 * `php artisan rastro:onboard-company` (ADR 0005).
 */
final class PartnerController
{
    public function index(Request $request, PartnerRepository $partners): JsonResponse
    {
        $role = $request->enum('role', PartnerRole::class);

        return response()->json(['data' => PartnerResource::collection($partners->all($role))->resolve()]);
    }

    public function show(string $id, PartnerRepository $partners): JsonResponse
    {
        $partner = $partners->findById($id) ?? throw NotFoundException::resource('Empresa', $id);

        return response()->json(['data' => PartnerResource::make($partner)->resolve()]);
    }
}
