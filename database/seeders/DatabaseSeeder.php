<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Partner\RegisterPartner;
use App\Application\Shared\IdGenerator;
use App\Domain\Partner\Cnpj;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    private const DEMO_PASSWORD = 'password';

    public function run(RegisterPartner $register, PartnerRepository $partners, IdGenerator $ids): void
    {
        $this->call(EmissionFactorSeeder::class);

        $demo = [
            ['Indústria Exemplo S.A.', '11.222.333/0001-81', PartnerRole::Generator, false, 'gerador@exemplo.test'],
            ['Transportes Rota Verde Ltda', '11.444.777/0001-61', PartnerRole::Transporter, true, 'transportador@exemplo.test'],
            ['Central de Tratamento Ambiental', '12.345.678/0001-95', PartnerRole::Receiver, true, 'destinador@exemplo.test'],
            ['Cooperativa de Reciclagem Nova', '12.ABC.345/01DE-35', PartnerRole::Receiver, false, null],
        ];

        foreach ($demo as [$name, $cnpj, $role, $hazardousLicense, $email]) {
            $company = $partners->findByCnpj(Cnpj::fromString($cnpj))
                ?? $register->handle($name, $cnpj, $role, $hazardousLicense);

            if ($email !== null && app()->environment('local')) {
                $this->demoUser($company, $email, $ids);
            }
        }
    }

    private function demoUser(Partner $company, string $email, IdGenerator $ids): void
    {
        UserModel::query()->firstOrCreate(['email' => $email], [
            'id' => $ids->generate(),
            'partner_id' => $company->id,
            'name' => 'Demonstração '.$company->name,
            'password' => self::DEMO_PASSWORD,
        ]);
    }
}
