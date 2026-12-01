<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Manifest\ManifestRepository;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class ManifestNumberingTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_02_000003_create_manifest_number_sequences_table.php';

    private Partner $generator;

    private Partner $transporter;

    private Partner $receiver;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');

        $this->generator = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);
        $this->transporter = $this->company('Transporte Verde', '11444777000161', PartnerRole::Transporter);
        $this->receiver = $this->company('Aterro Licenciado', '12345678000195', PartnerRole::Receiver);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function emissoes_que_reservam_numero_ao_mesmo_tempo_recebem_numeros_diferentes(): void
    {
        $manifests = $this->app->make(ManifestRepository::class);

        $this->assertSame('2026-000001', $manifests->reserveNumber(2026));
        $this->assertSame('2026-000002', $manifests->reserveNumber(2026));
    }

    #[Test]
    public function emissao_recusada_nao_consome_numero(): void
    {
        $this->as($this->generator)->postJson('/api/manifests', $this->payload(hazardous: true))
            ->assertUnprocessable();

        $this->as($this->generator)->postJson('/api/manifests', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.number', '2026-000001');
    }

    #[Test]
    public function numeracao_recomeca_a_cada_ano(): void
    {
        $this->as($this->generator)->postJson('/api/manifests', $this->payload())->assertJsonPath('data.number', '2026-000001');
        $this->as($this->generator)->postJson('/api/manifests', $this->payload())->assertJsonPath('data.number', '2026-000002');

        CarbonImmutable::setTestNow('2027-01-01 08:00:00');
        $this->as($this->generator)->postJson('/api/manifests', $this->payload())->assertJsonPath('data.number', '2027-000001');
    }

    #[Test]
    public function sequencia_continua_de_onde_os_mtrs_existentes_pararam(): void
    {
        $this->as($this->generator)->postJson('/api/manifests', $this->payload())->assertCreated();
        $this->as($this->generator)->postJson('/api/manifests', $this->payload())->assertCreated();
        DB::table('manifest_number_sequences')->delete();

        $migration = require database_path(self::MIGRATION);
        $migration->backfillFromExistingManifests();

        $this->as($this->generator)->postJson('/api/manifests', $this->payload())
            ->assertJsonPath('data.number', '2026-000003');
    }

    /** @return array<string, mixed> */
    private function payload(bool $hazardous = false): array
    {
        return [
            'transporter_id' => $this->transporter->id,
            'receiver_id' => $this->receiver->id,
            'distance_km' => 150,
            'items' => [$hazardous
                ? ['ibama_code' => '13 02 05*', 'description' => 'Óleo lubrificante usado', 'class' => 'I', 'quantity_kg' => 200]
                : ['ibama_code' => '15 01 01', 'description' => 'Embalagens de papel e cartão', 'class' => 'IIA', 'quantity_kg' => 2000]],
        ];
    }
}
