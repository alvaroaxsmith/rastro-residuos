<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Manifest\ReceiveManifest;
use App\Application\Shared\Clock;
use App\Application\Shared\IdGenerator;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Manifest\TransportEmissionCalculator;
use App\Domain\Partner\PartnerRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentEmissionFactorRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentManifestRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentPartnerRepository;
use App\Infrastructure\Support\SystemClock;
use App\Infrastructure\Support\UuidGenerator;
use Illuminate\Support\ServiceProvider;

/**
 * Composition root: liga as interfaces do domínio/aplicação às implementações.
 */
class AppServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        Clock::class => SystemClock::class,
        IdGenerator::class => UuidGenerator::class,
        PartnerRepository::class => EloquentPartnerRepository::class,
        ManifestRepository::class => EloquentManifestRepository::class,
        EmissionFactorRepository::class => EloquentEmissionFactorRepository::class,
    ];

    public function register(): void
    {
        $this->app->singleton(TransportEmissionCalculator::class, fn () => new TransportEmissionCalculator(
            (float) config('esg.transport_factor_kgco2e_per_tkm'),
        ));

        $this->app->bind(ReceiveManifest::class, fn ($app) => new ReceiveManifest(
            $app->make(ManifestRepository::class),
            $app->make(Clock::class),
            (float) config('esg.weight_divergence_tolerance'),
        ));
    }
}
