<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Vehicle\DeactivateVehicle;
use App\Application\Vehicle\ListFleet;
use App\Application\Vehicle\RegisterVehicle;
use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Domain\Shared\Actor;
use App\Http\Requests\StoreVehicleRequest;
use App\Http\Resources\VehicleResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class VehicleController
{
    public function index(Actor $actor, ListFleet $listFleet): JsonResponse
    {
        return response()->json(['data' => VehicleResource::collection($listFleet->handle($actor))->resolve()]);
    }

    public function store(StoreVehicleRequest $request, Actor $actor, RegisterVehicle $registerVehicle): JsonResponse
    {
        $vehicle = $registerVehicle->handle(
            $actor,
            $request->string('vehicle_plate')->toString(),
            VehicleType::from($request->string('vehicle_type')->toString()),
            $request->enum('fuel', Fuel::class) ?? Fuel::Diesel,
        );

        return (new VehicleResource($vehicle))->response()->setStatusCode(201);
    }

    public function destroy(string $id, Actor $actor, DeactivateVehicle $deactivateVehicle): Response
    {
        $deactivateVehicle->handle($actor, $id);

        return response()->noContent();
    }
}
