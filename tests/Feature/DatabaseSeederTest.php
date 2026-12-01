<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\PartnerRepository;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * O docker compose roda `migrate --seed` a cada subida do container; o seed
 * precisa ser idempotente para a segunda subida não falhar.
 */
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
}
