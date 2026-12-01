<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Report\EmissionsByGenerator;
use App\Http\Requests\ShowEmissionsReportRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

final class EmissionsReportController
{
    public function __invoke(ShowEmissionsReportRequest $request, EmissionsByGenerator $report): JsonResponse
    {
        $from = CarbonImmutable::parse($request->string('from')->toString())->startOfDay();
        $to = CarbonImmutable::parse($request->string('to')->toString())->endOfDay();

        return response()->json([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'factor_kgco2e_per_tkm' => config('esg.transport_factor_kgco2e_per_tkm'),
            'data' => $report->handle($from, $to),
        ]);
    }
}
