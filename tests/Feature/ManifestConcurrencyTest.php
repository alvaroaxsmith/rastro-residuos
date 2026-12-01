<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Emission\EmissionFactor;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Emission\VehicleType;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestChangedConcurrentlyException;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Manifest\ManifestStatus;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\Actor;
use App\Domain\Vehicle\Vehicle;
use App\Infrastructure\Persistence\Eloquent\Models\ManifestEventModel;
use Carbon\CarbonImmutable;
use Database\Seeders\EmissionFactorSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class ManifestConcurrencyTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private Partner $generator;

    private Partner $transporter;

    private ManifestRepository $manifests;

    private Vehicle $vehicle;

    private string $manifestId;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $this->seed(EmissionFactorSeeder::class);

        $this->generator = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);
        $this->transporter = $this->company('Transporte Verde', '11444777000161', PartnerRole::Transporter);
        $receiver = $this->company('Aterro Licenciado', '12345678000195', PartnerRole::Receiver);
        $this->manifests = $this->app->make(ManifestRepository::class);
        $this->vehicle = $this->vehicleOf($this->transporter);

        $this->manifestId = $this->as($this->generator)->postJson('/api/manifests', [
            'transporter_id' => $this->transporter->id,
            'receiver_id' => $receiver->id,
            'distance_km' => 150,
            'items' => [['ibama_code' => '15 01 01', 'description' => 'Papelão', 'class' => 'IIA', 'quantity_kg' => 2000]],
        ])->assertCreated()->json('data.id');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function transicoes_simultaneas_no_mesmo_mtr_so_a_primeira_vale(): void
    {
        $seenByTransporter = $this->load();
        $seenByGenerator = $this->load();

        $seenByTransporter->dispatch($this->actor($this->transporter), $this->now(), $this->vehicle, $this->carretaFactor());
        $seenByGenerator->cancel($this->actor($this->generator), $this->now(), 'Coleta remarcada pelo cliente');

        $this->manifests->save($seenByTransporter);

        try {
            $this->manifests->save($seenByGenerator);
            $this->fail('o cancelamento partiu de um MTR que já tinha sido despachado');
        } catch (ManifestChangedConcurrentlyException) {
            $this->assertSame(ManifestStatus::InTransit, $this->load()->status());
            $this->assertSame(
                ['manifesto.emitido', 'manifesto.despachado'],
                ManifestEventModel::query()->where('manifest_id', $this->manifestId)->orderBy('id')->pluck('type')->all(),
            );
        }
    }

    #[Test]
    public function transicoes_em_sequencia_no_mesmo_mtr_sao_aceitas(): void
    {
        $mtr = $this->load();
        $mtr->dispatch($this->actor($this->transporter), $this->now(), $this->vehicle, $this->carretaFactor());
        $this->manifests->save($mtr);

        $reloaded = $this->load();
        $this->assertSame(ManifestStatus::InTransit, $reloaded->status());
        $this->assertSame(2, $reloaded->version());
    }

    #[Test]
    public function api_responde_409_quando_o_mtr_mudou_durante_a_acao(): void
    {
        $this->app->bind(ManifestRepository::class, fn () => new class($this->manifests) implements ManifestRepository
        {
            public function __construct(private ManifestRepository $inner) {}

            public function save(Manifest $manifest): void
            {
                throw ManifestChangedConcurrentlyException::detected();
            }

            public function findById(string $id): ?Manifest
            {
                return $this->inner->findById($id);
            }

            public function reserveNumber(int $year): string
            {
                return $this->inner->reserveNumber($year);
            }

            public function history(string $manifestId): array
            {
                return $this->inner->history($manifestId);
            }

            public function receivedBetween(DateTimeImmutable $from, DateTimeImmutable $to, string $generatorId): array
            {
                return $this->inner->receivedBetween($from, $to, $generatorId);
            }
        });

        $this->as($this->generator)
            ->postJson("/api/manifests/{$this->manifestId}/cancel", ['reason' => 'Coleta remarcada pelo cliente'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'O MTR foi alterado por outra ação enquanto esta era processada. Consulte o MTR e tente de novo.');
    }

    #[Test]
    public function mtr_anterior_ao_controle_de_versao_recebe_a_versao_pela_trilha_de_auditoria(): void
    {
        $mtr = $this->load();
        $mtr->dispatch($this->actor($this->transporter), $this->now(), $this->vehicle, $this->carretaFactor());
        $this->manifests->save($mtr);
        DB::table('manifests')->update(['version' => 0]);

        $migration = require database_path('migrations/2026_12_02_000002_add_version_to_manifests_table.php');
        $migration->backfillVersions();

        $this->assertSame(2, $this->load()->version());
    }

    private function load(): Manifest
    {
        return $this->manifests->findById($this->manifestId) ?? throw new RuntimeException('MTR não encontrado');
    }

    private function actor(Partner $company): Actor
    {
        return new Actor($company->id, 'usuario-de-teste');
    }

    private function now(): DateTimeImmutable
    {
        return CarbonImmutable::now()->toDateTimeImmutable();
    }

    private function carretaFactor(): EmissionFactor
    {
        return $this->app->make(EmissionFactorRepository::class)->effectiveFor(VehicleType::Carreta, $this->now())
            ?? throw new RuntimeException('sem fator de carreta');
    }
}
