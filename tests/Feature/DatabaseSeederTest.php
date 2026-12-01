<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\PartnerRepository;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function seed_pode_rodar_mais_de_uma_vez_sem_duplicar_empresas(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertCount(4, $this->app->make(PartnerRepository::class)->all());
    }

    #[Test]
    public function em_ambiente_local_cria_um_usuario_de_demonstracao_por_papel(): void
    {
        $this->app['env'] = 'local';

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertEqualsCanonicalizing(
            ['gerador@exemplo.test', 'transportador@exemplo.test', 'destinador@exemplo.test'],
            UserModel::query()->pluck('email')->all(),
        );

        $this->postJson('/api/auth/tokens', [
            'email' => 'destinador@exemplo.test',
            'password' => 'password',
            'device_name' => 'teste',
        ])->assertCreated();
    }

    #[Test]
    public function fora_do_ambiente_local_nao_cria_usuarios(): void
    {
        $this->app['env'] = 'staging';

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, UserModel::query()->count());
    }
}
