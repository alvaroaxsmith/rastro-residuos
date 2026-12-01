<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Shared\Clock;
use App\Domain\Emission\EmissionFactor;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Emission\VehicleType;
use App\Http\Requests\ListEmissionFactorsRequest;
use App\Http\Resources\EmissionFactorResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Consulta somente leitura: quais tipos de veículo existem e de onde vem cada
 * fator. Fatores entram pelo CSV versionado, não pela API (ADR 0004).
 */
final class EmissionFactorController
{
    public function index(ListEmissionFactorsRequest $request, EmissionFactorRepository $factors, Clock $clock): JsonResponse
    {
        $at = $request->filled('at')
            ? CarbonImmutable::parse($request->string('at')->toString())
            : CarbonImmutable::instance($clock->now());

        $order = array_flip(array_map(fn (VehicleType $t) => $t->value, VehicleType::cases()));
        $effective = $factors->effectiveAt($at);
        usort($effective, fn (EmissionFactor $a, EmissionFactor $b) => $order[$a->vehicleType->value ?? ''] <=> $order[$b->vehicleType->value ?? '']);

        return response()->json([
            'at' => $at->toDateString(),
            'data' => EmissionFactorResource::collection($effective)->resolve(),
        ]);
    }
}
