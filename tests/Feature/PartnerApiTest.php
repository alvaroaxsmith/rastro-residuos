<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\PartnerRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class PartnerApiTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    #[Test]
    public function diretorio_filtra_empresas_por_papel(): void
    {
        $generator = $this->company('G', '11222333000181', PartnerRole::Generator);
        $this->company('T', '11444777000161', PartnerRole::Transporter);
        $this->actingAsCompany($generator);

        $this->getJson('/api/partners?role=transportador')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'T');
    }

    #[Test]
    public function consulta_uma_empresa_com_cnpj_formatado(): void
    {
        $receiver = $this->company('Recicla Tudo Ltda', '12345678000195', PartnerRole::Receiver, hazardousLicense: true);
        $this->actingAsCompany($receiver);

        $this->getJson("/api/partners/{$receiver->id}")
            ->assertOk()
            ->assertJsonPath('data.cnpj', '12.345.678/0001-95')
            ->assertJsonPath('data.hazardous_license', true);
    }
}
