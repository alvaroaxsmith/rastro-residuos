<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use Carbon\CarbonImmutable;
use Database\Seeders\EmissionFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class ParticipationIsolationTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private Partner $generator;

    private Partner $transporter;

    private Partner $receiver;

    private Partner $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $this->seed(EmissionFactorSeeder::class);

        $this->generator = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);
        $this->transporter = $this->company('Transporte Verde', '11444777000161', PartnerRole::Transporter);
        $this->receiver = $this->company('Aterro Licenciado', '12345678000195', PartnerRole::Receiver);
        $this->outsider = $this->company('Outra Indústria', '45723174000110', PartnerRole::Generator);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function o_gerador_do_token_emite_sem_informar_generator_id(): void
    {
        $this->as($this->generator)
            ->postJson('/api/manifests', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.generator_id', $this->generator->id);
    }

    #[Test]
    public function empresa_que_nao_e_geradora_nao_emite(): void
    {
        $this->as($this->transporter)
            ->postJson('/api/manifests', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Só empresas geradoras emitem MTR.');
    }

    #[Test]
    public function as_tres_partes_veem_o_mtr_e_o_historico(): void
    {
        $id = $this->issue();

        foreach ([$this->generator, $this->transporter, $this->receiver] as $participant) {
            $this->as($participant)->getJson("/api/manifests/{$id}")->assertOk();
            $this->as($participant)->getJson("/api/manifests/{$id}/history")->assertOk();
        }
    }

    #[Test]
    public function quem_nao_participa_recebe_404_como_se_o_mtr_nao_existisse(): void
    {
        $id = $this->issue();
        $notFound = "MTR não encontrado: {$id}";

        $this->as($this->outsider)->getJson("/api/manifests/{$id}")->assertNotFound()->assertJsonPath('message', $notFound);
        $this->as($this->outsider)->getJson("/api/manifests/{$id}/history")->assertNotFound();
        $this->as($this->outsider)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'carreta'])->assertNotFound();
        $this->as($this->outsider)->postJson("/api/manifests/{$id}/cancel", ['reason' => 'Tentativa de outra empresa'])->assertNotFound();
    }

    #[Test]
    public function cada_acao_e_permitida_so_ao_papel_dela_no_mtr(): void
    {
        $id = $this->issue();

        $this->as($this->generator)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'carreta'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Só o transportador do MTR pode despachá-lo.');
        $this->as($this->receiver)->postJson("/api/manifests/{$id}/cancel", ['reason' => 'Destinador não aceita a carga'])
            ->assertForbidden();

        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'carreta'])
            ->assertOk();

        $this->as($this->transporter)->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 2000])
            ->assertForbidden()
            ->assertJsonPath('message', 'Só o destinador do MTR pode registrar o recebimento.');
        $this->as($this->receiver)->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 2000])
            ->assertOk();
    }

    #[Test]
    public function relatorio_mostra_so_os_mtrs_do_gerador_autenticado(): void
    {
        $this->deliver($this->generator);
        $this->deliver($this->outsider);

        $this->as($this->generator)->getJson('/api/reports/emissions?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.generator_id', $this->generator->id);
    }

    #[Test]
    public function relatorio_de_emissoes_e_so_para_geradores(): void
    {
        $this->as($this->transporter)->getJson('/api/reports/emissions?from=2026-11-01&to=2026-11-30')
            ->assertForbidden()
            ->assertJsonPath('message', 'O relatório de emissões é do gerador.');
    }

    private function issue(?Partner $generator = null): string
    {
        return $this->as($generator ?? $this->generator)->postJson('/api/manifests', $this->payload())->json('data.id');
    }

    private function deliver(Partner $generator): void
    {
        $id = $this->issue($generator);
        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'carreta']);
        $this->as($this->receiver)->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 2000]);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'transporter_id' => $this->transporter->id,
            'receiver_id' => $this->receiver->id,
            'distance_km' => 150,
            'items' => [['ibama_code' => '15 01 01', 'description' => 'Papel', 'class' => 'IIA', 'quantity_kg' => 2000]],
        ];
    }
}
