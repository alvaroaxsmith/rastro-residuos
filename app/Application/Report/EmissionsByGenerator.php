<?php

declare(strict_types=1);

namespace App\Application\Report;

use App\Domain\Manifest\ManifestRepository;
use App\Domain\Manifest\TransportEmissionCalculator;
use App\Domain\Partner\PartnerRepository;
use DateTimeImmutable;

/**
 * Relatório de emissões do transporte de resíduos por gerador, considerando
 * apenas MTRs recebidos no período (peso efetivamente transportado).
 */
final class EmissionsByGenerator
{
    public function __construct(
        private readonly ManifestRepository $manifests,
        private readonly PartnerRepository $partners,
        private readonly TransportEmissionCalculator $calculator,
    ) {}

    /**
     * @return array<int, array{gerador_id: string, gerador: string, mtrs: int, peso_kg: float, emissoes_kg_co2e: float}>
     */
    public function handle(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = [];

        foreach ($this->manifests->receivedBetween($from, $to) as $manifest) {
            $key = $manifest->generatorId;
            $rows[$key] ??= [
                'gerador_id' => $key,
                'gerador' => $this->partners->findById($key)?->name ?? '(removido)',
                'mtrs' => 0,
                'peso_kg' => 0.0,
                'emissoes_kg_co2e' => 0.0,
            ];

            $rows[$key]['mtrs']++;
            $rows[$key]['peso_kg'] += $manifest->receivedWeightKg() ?? $manifest->totalWeightKg();
            $rows[$key]['emissoes_kg_co2e'] = round(
                $rows[$key]['emissoes_kg_co2e'] + $this->calculator->forManifest($manifest),
                3,
            );
        }

        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => $b['emissoes_kg_co2e'] <=> $a['emissoes_kg_co2e']);

        return $rows;
    }
}
