<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Manifest\CancelManifest;
use App\Application\Manifest\DispatchManifest;
use App\Application\Manifest\IssueManifest;
use App\Application\Manifest\ReceiveManifest;
use App\Application\Manifest\ShowManifest;
use App\Application\Manifest\ShowManifestHistory;
use App\Domain\Emission\VehicleType;
use App\Domain\Manifest\ManifestEvent;
use App\Domain\Shared\Actor;
use App\Http\Requests\CancelManifestRequest;
use App\Http\Requests\DispatchManifestRequest;
use App\Http\Requests\ReceiveManifestRequest;
use App\Http\Requests\StoreManifestRequest;
use App\Http\Resources\ManifestResource;
use Illuminate\Http\JsonResponse;

final class ManifestController
{
    public function store(StoreManifestRequest $request, Actor $actor, IssueManifest $issue): JsonResponse
    {
        $manifest = $issue->handle(
            by: $actor,
            transporterId: $request->string('transporter_id')->toString(),
            receiverId: $request->string('receiver_id')->toString(),
            items: $request->validated('items'),
            distanceKm: $request->float('distance_km'),
        );

        return (new ManifestResource($manifest, $actor))->response()->setStatusCode(201);
    }

    public function show(string $id, Actor $actor, ShowManifest $showManifest): ManifestResource
    {
        return new ManifestResource($showManifest->handle($actor, $id), $actor);
    }

    public function dispatch(string $id, DispatchManifestRequest $request, Actor $actor, DispatchManifest $dispatchManifest): ManifestResource
    {
        return new ManifestResource($dispatchManifest->handle(
            $actor,
            $id,
            $request->string('vehicle_plate')->toString(),
            VehicleType::from($request->string('vehicle_type')->toString()),
        ), $actor);
    }

    public function receive(string $id, ReceiveManifestRequest $request, Actor $actor, ReceiveManifest $receiveManifest): ManifestResource
    {
        return new ManifestResource($receiveManifest->handle($actor, $id, $request->float('received_weight_kg')), $actor);
    }

    public function cancel(string $id, CancelManifestRequest $request, Actor $actor, CancelManifest $cancelManifest): ManifestResource
    {
        return new ManifestResource($cancelManifest->handle($actor, $id, $request->string('reason')->toString()), $actor);
    }

    public function history(string $id, Actor $actor, ShowManifestHistory $showHistory): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn (ManifestEvent $e) => [
                'type' => $e->type,
                'occurred_at' => $e->occurredAt->format(DATE_ATOM),
                'payload' => $e->payload,
                'actor' => $e->actor === null ? null : [
                    'partner_id' => $e->actor->partnerId,
                    'user_id' => $e->actor->userId,
                ],
            ], $showHistory->handle($actor, $id)),
        ]);
    }
}
