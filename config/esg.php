<?php

declare(strict_types=1);

return [
    /*
    | Fator de emissão do transporte rodoviário de resíduos, em kg CO2e por
    | tonelada-quilômetro (t·km). O valor padrão é ILUSTRATIVO: em produção
    | ele deve vir de uma base oficial (ex.: Programa Brasileiro GHG Protocol)
    | e variar por tipo de veículo e combustível.
    */
    'transport_factor_kgco2e_per_tkm' => (float) env('ESG_TRANSPORT_FACTOR', 0.1),

    // Divergência máxima aceita entre o peso declarado na emissão e o recebido.
    'weight_divergence_tolerance' => (float) env('ESG_WEIGHT_TOLERANCE', 0.05),
];
