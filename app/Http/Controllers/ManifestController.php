<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Manifest\CancelManifest;
use App\Application\Manifest\DispatchManifest;
use App\Application\Manifest\IssueManifest;
use App\Application\Manifest\ReceiveManifest;
use App\Application\Shared\NotFoundException;
use App\Domain\Emission\VehicleType;
use App\Domain\Manifest\ManifestEvent;
use App\Domain\Manifest\ManifestRepository;
use App\Http\Requests\CancelManifestRequest;
use App\Http\Requests\DispatchManifestRequest;
use App\Http\Requests\ReceiveManifestRequest;
use App\Http\Requests\StoreManifestRequest;
use App\Http\Resources\ManifestResource;
use Illuminate\Http\JsonResponse;

/**
 * Controller fino: valida a entrada, chama o caso de uso e formata a saída.
 */
final class ManifestController
{
    public function store(StoreManifestRequest $request, IssueManifest $issue): JsonResponse
    {
        $manifest = $issue->handle(
            generatorId: $request->string('generator_id')->toString(),
            transporterId: $request->string('transporter_id')->toString(),
            receiverId: $request->string('receiver_id')->toString(),
            items: $request->validated('items'),
            distanceKm: $request->float('distance_km'),
        );

        return (new ManifestResource($manifest))->response()->setStatusCode(201);
    }

    public function show(string $id, ManifestRepository $manifests): ManifestResource
    {
        return new ManifestResource($manifests->findById($id) ?? throw NotFoundException::resource('MTR', $id));
    }

    public function dispatch(string $id, DispatchManifestRequest $request, DispatchManifest $dispatchManifest): ManifestResource
    {
        return new ManifestResource($dispatchManifest->handle(
            $id,
            $request->string('vehicle_plate')->toString(),
            VehicleType::from($request->string('vehicle_type')->toString()),
        ));
    }

    public function receive(string $id, ReceiveManifestRequest $request, ReceiveManifest $receiveManifest): ManifestResource
    {
        return new ManifestResource($receiveManifest->handle($id, $request->float('received_weight_kg')));
    }

    public function cancel(string $id, CancelManifestRequest $request, CancelManifest $cancelManifest): ManifestResource
    {
        return new ManifestResource($cancelManifest->handle($id, $request->string('reason')->toString()));
    }

    public function history(string $id, ManifestRepository $manifests): JsonResponse
    {
        $manifests->findById($id) ?? throw NotFoundException::resource('MTR', $id);

        return response()->json([
            'data' => array_map(fn (ManifestEvent $e) => [
                'type' => $e->type,
                'occurred_at' => $e->occurredAt->format(DATE_ATOM),
                'payload' => $e->payload,
            ], $manifests->history($id)),
        ]);
    }
}
