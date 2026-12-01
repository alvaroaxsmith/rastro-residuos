<?php

declare(strict_types=1);

return [
    // Divergência máxima aceita entre o peso declarado na emissão e o recebido.
    'weight_divergence_tolerance' => (float) env('ESG_WEIGHT_TOLERANCE', 0.05),
];
