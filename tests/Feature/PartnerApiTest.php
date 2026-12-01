<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PartnerApiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function cadastra_empresa_com_cnpj_formatado(): void
    {
        $this->postJson('/api/partners', [
            'name' => 'Recicla Tudo Ltda',
            'cnpj' => '11222333000181',
            'role' => 'destinador',
            'hazardous_license' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.cnpj', '11.222.333/0001-81')
            ->assertJsonPath('data.hazardous_license', true);
    }

    #[Test]
    public function rejeita_cnpj_invalido_e_duplicado(): void
    {
        $payload = ['name' => 'A', 'cnpj' => '11.222.333/0001-81', 'role' => 'gerador'];

        $this->postJson('/api/partners', [...$payload, 'cnpj' => '11.222.333/0001-82'])->assertStatus(422);
        $this->postJson('/api/partners', $payload)->assertCreated();
        $this->postJson('/api/partners', $payload)
            ->assertStatus(422)
            ->assertJsonPath('message', 'CNPJ 11.222.333/0001-81 já está cadastrado.');
    }

    #[Test]
    public function filtra_por_papel(): void
    {
        $this->postJson('/api/partners', ['name' => 'G', 'cnpj' => '11222333000181', 'role' => 'gerador']);
        $this->postJson('/api/partners', ['name' => 'T', 'cnpj' => '11444777000161', 'role' => 'transportador']);

        $this->getJson('/api/partners?role=transportador')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'T');
    }
}
