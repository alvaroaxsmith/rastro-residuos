<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Application\Partner\RegisterPartner;
use App\Application\Vehicle\RegisterVehicle;
use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Domain\Partner\Cnpj;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\Actor;
use App\Domain\Vehicle\Vehicle;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

trait CreatesCompanies
{
    protected function company(string $name, string $cnpj, PartnerRole $role, bool $hazardousLicense = false): Partner
    {
        $partners = $this->app->make(PartnerRepository::class);

        return $partners->findByCnpj(Cnpj::fromString($cnpj))
            ?? $this->app->make(RegisterPartner::class)->handle($name, $cnpj, $role, $hazardousLicense);
    }

    protected function vehicleOf(Partner $transporter, string $plate = 'ABC1234', VehicleType $type = VehicleType::Carreta): Vehicle
    {
        return $this->app->make(RegisterVehicle::class)
            ->handle(new Actor($transporter->id, 'usuario-de-teste'), $plate, $type, Fuel::Diesel);
    }

    protected function userOf(Partner $company, ?string $email = null, string $password = 'senha-de-teste-123'): UserModel
    {
        return UserModel::query()->create([
            'id' => (string) Str::uuid7(),
            'partner_id' => $company->id,
            'name' => 'Usuário '.$company->name,
            'email' => $email ?? Str::slug($company->name).'-'.Str::random(6).'@exemplo.test',
            'password' => $password,
        ]);
    }

    protected function actingAsCompany(Partner $company): UserModel
    {
        $this->app['auth']->forgetGuards();
        $user = $this->userOf($company);
        Sanctum::actingAs($user);

        return $user;
    }

    protected function as(Partner $company): static
    {
        $this->actingAsCompany($company);

        return $this;
    }
}
