<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Report\EmissionsByGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EmissionsReportController
{
    public function __invoke(Request $request, EmissionsByGenerator $report): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($data['from'])->startOfDay();
        $to = CarbonImmutable::parse($data['to'])->endOfDay();

        return response()->json([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'factor_kgco2e_per_tkm' => config('esg.transport_factor_kgco2e_per_tkm'),
            'data' => $report->handle($from, $to),
        ]);
    }
}
