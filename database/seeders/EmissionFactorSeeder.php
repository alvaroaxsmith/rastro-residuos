<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Shared\IdGenerator;
use App\Infrastructure\Persistence\Eloquent\Models\EmissionFactorModel;
use Illuminate\Database\Seeder;
use RuntimeException;
use SplFileObject;

/**
 * Carrega os fatores de emissão de database/data/emission-factors.csv.
 *
 * São dados de referência: o despacho de um MTR depende deles. Idempotente
 * (pula fonte + versão + tipo + combustível já cadastrados), então pode rodar
 * em todo deploy: `php artisan db:seed --class=EmissionFactorSeeder`.
 */
class EmissionFactorSeeder extends Seeder
{
    public function run(IdGenerator $ids): void
    {
        $file = new SplFileObject(database_path('data/emission-factors.csv'));
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);

        $header = null;

        foreach ($file as $row) {
            if (! is_array($row) || $row === [null]) {
                continue;
            }

            if ($header === null) {
                $header = $row;

                continue;
            }

            $data = array_combine($header, $row);

            if ($data === false) {
                throw new RuntimeException('Linha com número de colunas diferente do cabeçalho em emission-factors.csv.');
            }

            $exists = EmissionFactorModel::query()
                ->where('source', $data['source'])
                ->where('source_version', $data['source_version'])
                ->where('vehicle_type', $data['vehicle_type'])
                ->where('fuel', $data['fuel'])
                ->exists();

            if (! $exists) {
                EmissionFactorModel::query()->create(['id' => $ids->generate(), ...$data]);
            }
        }
    }
}
