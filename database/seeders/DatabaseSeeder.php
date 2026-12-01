<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Partner\RegisterPartner;
use App\Domain\Partner\PartnerRole;
use Illuminate\Database\Seeder;

/**
 * Dados de demonstração criados pelo próprio caso de uso, para que as
 * regras de domínio (CNPJ, duplicidade) também valham no seed.
 */
class DatabaseSeeder extends Seeder
{
    public function run(RegisterPartner $register): void
    {
        $register->handle('Indústria Exemplo S.A.', '11.222.333/0001-81', PartnerRole::Generator, false);
        $register->handle('Transportes Rota Verde Ltda', '11.444.777/0001-61', PartnerRole::Transporter, true);
        $register->handle('Central de Tratamento Ambiental', '12.345.678/0001-95', PartnerRole::Receiver, true);
        // CNPJ alfanumérico (formato válido a partir de julho/2026).
        $register->handle('Cooperativa de Reciclagem Nova', '12.ABC.345/01DE-35', PartnerRole::Receiver, false);
    }
}
