<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Partner\RegisterPartner;
use App\Domain\Partner\Cnpj;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(RegisterPartner $register, PartnerRepository $partners): void
    {
        $this->call(EmissionFactorSeeder::class);

        $demo = [
            ['Indústria Exemplo S.A.', '11.222.333/0001-81', PartnerRole::Generator, false],
            ['Transportes Rota Verde Ltda', '11.444.777/0001-61', PartnerRole::Transporter, true],
            ['Central de Tratamento Ambiental', '12.345.678/0001-95', PartnerRole::Receiver, true],

            ['Cooperativa de Reciclagem Nova', '12.ABC.345/01DE-35', PartnerRole::Receiver, false],
        ];

        foreach ($demo as [$name, $cnpj, $role, $hazardousLicense]) {
            if ($partners->findByCnpj(Cnpj::fromString($cnpj)) === null) {
                $register->handle($name, $cnpj, $role, $hazardousLicense);
            }
        }
    }
}
