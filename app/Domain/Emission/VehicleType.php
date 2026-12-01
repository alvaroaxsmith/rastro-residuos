<?php

declare(strict_types=1);

namespace App\Domain\Emission;

/**
 * Categorias de veículo de carga no vocabulário do transportador brasileiro.
 * O mapeamento para as classes do DEFRA fica em database/data/emission-factors.csv
 * (ver ADR 0004).
 */
enum VehicleType: string
{
    case Vuc = 'vuc';           // Veículo Urbano de Carga
    case Toco = 'toco';         // caminhão de 2 eixos
    case Truck = 'truck';       // caminhão de 3 eixos
    case Carreta = 'carreta';   // cavalo mecânico + semirreboque
    case Bitrem = 'bitrem';     // cavalo + 2 semirreboques
    case Rodotrem = 'rodotrem'; // cavalo + 2 semirreboques com dolly
}
