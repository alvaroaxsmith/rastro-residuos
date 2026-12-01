<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Manifest\CancelManifest;
use App\Application\Manifest\DispatchManifest;
use App\Application\Manifest\IssueManifest;
use App\Application\Manifest\ReceiveManifest;
use App\Application\Shared\NotFoundException;
use App\Domain\Manifest\ManifestEvent;
use App\Domain\Manifest\ManifestRepository;
use App\Http\Requests\StoreManifestRequest;
use App\Http\Resources\ManifestResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller fino: valida a entrada, chama o caso de uso e formata a saída.
 */
final class ManifestController
{
    public function store(StoreManifestRequest $request, IssueManifest $issue): JsonResponse
    {
        $manifest = $issue->handle(
            generatorId: (string) $request->input('generator_id'),
            transporterId: (string) $request->input('transporter_id'),
            receiverId: (string) $request->input('receiver_id'),
            items: $request->validated('items'),
            distanceKm: (float) $request->input('distance_km'),
        );

        return (new ManifestResource($manifest))->response()->setStatusCode(201);
    }

    public function show(string $id, ManifestRepository $manifests): ManifestResource
    {
        return new ManifestResource($manifests->findById($id) ?? throw NotFoundException::resource('MTR', $id));
    }

    public function dispatch(string $id, Request $request, DispatchManifest $dispatchManifest): ManifestResource
    {
        $data = $request->validate(['vehicle_plate' => ['required', 'string', 'max:8']]);

        return new ManifestResource($dispatchManifest->handle($id, $data['vehicle_plate']));
    }

    public function receive(string $id, Request $request, ReceiveManifest $receiveManifest): ManifestResource
    {
        $data = $request->validate(['received_weight_kg' => ['required', 'numeric', 'gt:0']]);

        return new ManifestResource($receiveManifest->handle($id, (float) $data['received_weight_kg']));
    }

    public function cancel(string $id, Request $request, CancelManifest $cancelManifest): ManifestResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return new ManifestResource($cancelManifest->handle($id, $data['reason']));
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
