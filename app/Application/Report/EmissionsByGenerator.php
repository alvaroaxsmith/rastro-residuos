<?php

declare(strict_types=1);

namespace App\Application\Report;

use App\Domain\Manifest\ManifestRepository;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\ActionNotAllowedException;
use App\Domain\Shared\Actor;
use DateTimeImmutable;

final readonly class EmissionsByGenerator
{
    public function __construct(
        private ManifestRepository $manifests,
        private PartnerRepository $partners,
    ) {}

    /** @return list<array{generator_id: string, generator: string, manifests: int, weight_kg: float, kg_co2e: float, wtt_kg_co2e: float, ttw_kg_co2e: float}> */
    public function handle(Actor $by, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ($this->partners->findById($by->partnerId)?->role !== PartnerRole::Generator) {
            throw ActionNotAllowedException::because('O relatório de emissões é do gerador.');
        }

        $rows = [];

        foreach ($this->manifests->receivedBetween($from, $to, $by->partnerId) as $manifest) {
            $key = $manifest->generatorId;
            $rows[$key] ??= [
                'generator_id' => $key,
                'generator' => $this->partners->findById($key)->name ?? '(removido)',
                'manifests' => 0,
                'weight_kg' => 0.0,
                'kg_co2e' => 0.0,
                'wtt_kg_co2e' => 0.0,
                'ttw_kg_co2e' => 0.0,
            ];

            $rows[$key]['manifests']++;
            $rows[$key]['weight_kg'] += $manifest->receivedWeightKg() ?? $manifest->totalWeightKg();

            $emissions = $manifest->transportEmissions();

            if ($emissions !== null) {
                $rows[$key]['wtt_kg_co2e'] = round($rows[$key]['wtt_kg_co2e'] + $emissions->wttKgCo2e, 3);
                $rows[$key]['ttw_kg_co2e'] = round($rows[$key]['ttw_kg_co2e'] + $emissions->ttwKgCo2e, 3);
                $rows[$key]['kg_co2e'] = round($rows[$key]['wtt_kg_co2e'] + $rows[$key]['ttw_kg_co2e'], 3);
            }
        }

        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => $b['kg_co2e'] <=> $a['kg_co2e']);

        return $rows;
    }
}
