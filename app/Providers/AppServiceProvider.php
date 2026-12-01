<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Manifest\ReceiveManifest;
use App\Application\Manifest\VisibleManifests;
use App\Application\Shared\Clock;
use App\Application\Shared\IdGenerator;
use App\Application\Shared\Transaction;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Shared\Actor;
use App\Domain\Vehicle\VehicleRepository;
use App\Infrastructure\Persistence\DatabaseTransaction;
use App\Infrastructure\Persistence\Eloquent\EloquentEmissionFactorRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentManifestRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentPartnerRepository;
use App\Infrastructure\Persistence\Eloquent\EloquentVehicleRepository;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Infrastructure\Support\SystemClock;
use App\Infrastructure\Support\UuidGenerator;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        Clock::class => SystemClock::class,
        IdGenerator::class => UuidGenerator::class,
        Transaction::class => DatabaseTransaction::class,
        PartnerRepository::class => EloquentPartnerRepository::class,
        ManifestRepository::class => EloquentManifestRepository::class,
        EmissionFactorRepository::class => EloquentEmissionFactorRepository::class,
        VehicleRepository::class => EloquentVehicleRepository::class,
    ];

    public function register(): void
    {
        $this->app->bind(ReceiveManifest::class, fn ($app) => new ReceiveManifest(
            $app->make(ManifestRepository::class),
            $app->make(VisibleManifests::class),
            $app->make(Clock::class),
            (float) config('esg.weight_divergence_tolerance'),
        ));

        $this->app->bind(Actor::class, function (): Actor {
            $user = Auth::user();

            if (! $user instanceof UserModel) {
                throw new AuthenticationException;
            }

            return new Actor($user->partner_id, $user->id);
        });
    }
}
