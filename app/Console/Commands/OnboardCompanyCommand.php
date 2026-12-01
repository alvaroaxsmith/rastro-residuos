<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Partner\RegisterPartner;
use App\Application\Shared\IdGenerator;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\DomainRuleViolationException;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OnboardCompanyCommand extends Command
{
    protected $signature = 'rastro:onboard-company
        {name : Razão social}
        {cnpj : CNPJ, com ou sem máscara}
        {role : gerador, transportador ou destinador}
        {email : E-mail do primeiro usuário}
        {--user-name= : Nome do primeiro usuário}
        {--hazardous-license : A empresa tem licença para resíduos perigosos}';

    protected $description = 'Cadastra uma empresa e o seu primeiro usuário';

    public function handle(RegisterPartner $register, IdGenerator $ids): int
    {
        $role = PartnerRole::tryFrom($this->stringArgument('role'));

        if ($role === null) {
            $this->error(sprintf('Papel inválido. Use um destes: %s.', implode(', ', array_map(fn (PartnerRole $r) => $r->value, PartnerRole::cases()))));

            return self::FAILURE;
        }

        $email = $this->stringArgument('email');

        if (UserModel::query()->where('email', $email)->exists()) {
            $this->error("O e-mail {$email} já está em uso.");

            return self::FAILURE;
        }

        $password = Str::password(24, symbols: false);

        try {
            $company = DB::transaction(function () use ($register, $ids, $role, $email, $password) {
                $company = $register->handle(
                    $this->stringArgument('name'),
                    $this->stringArgument('cnpj'),
                    $role,
                    (bool) $this->option('hazardous-license'),
                );

                UserModel::query()->create([
                    'id' => $ids->generate(),
                    'partner_id' => $company->id,
                    'name' => is_string($this->option('user-name')) ? $this->option('user-name') : 'Administrador '.$company->name,
                    'email' => $email,
                    'password' => $password,
                ]);

                return $company;
            });
        } catch (DomainRuleViolationException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Empresa cadastrada: {$company->name} ({$company->cnpj->formatted()}, {$company->role->value})");
        $this->line("Usuário: {$email}");
        $this->line("Senha: {$password}");
        $this->warn('Guarde esta senha agora: ela não será mostrada de novo.');

        return self::SUCCESS;
    }

    private function stringArgument(string $name): string
    {
        $value = $this->argument($name);

        return is_string($value) ? $value : '';
    }
}
