<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Partner\RegisterPartner;
use App\Application\Shared\NotFoundException;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Http\Requests\StorePartnerRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PartnerController
{
    public function index(Request $request, PartnerRepository $partners): JsonResponse
    {
        $role = $request->enum('role', PartnerRole::class);

        return response()->json(['data' => array_map($this->present(...), $partners->all($role))]);
    }

    public function store(StorePartnerRequest $request, RegisterPartner $register): JsonResponse
    {
        $partner = $register->handle(
            name: $request->string('name')->toString(),
            cnpj: $request->string('cnpj')->toString(),
            role: PartnerRole::from($request->string('role')->toString()),
            hazardousLicense: $request->boolean('hazardous_license'),
        );

        return response()->json(['data' => $this->present($partner)], 201);
    }

    public function show(string $id, PartnerRepository $partners): JsonResponse
    {
        $partner = $partners->findById($id) ?? throw NotFoundException::resource('Empresa', $id);

        return response()->json(['data' => $this->present($partner)]);
    }

    /** @return array<string, mixed> */
    private function present(Partner $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'cnpj' => $p->cnpj->formatted(),
            'role' => $p->role->value,
            'hazardous_license' => $p->hazardousLicense,
        ];
    }
}
