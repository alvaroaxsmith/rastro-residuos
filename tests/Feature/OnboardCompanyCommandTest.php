<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\Persistence\Eloquent\Models\PartnerModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OnboardCompanyCommandTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'rastro:onboard-company';

    #[Test]
    public function cria_empresa_e_primeiro_usuario_com_senha_que_permite_login(): void
    {
        $exitCode = Artisan::call(self::COMMAND, [
            'name' => 'Recicla Tudo Ltda',
            'cnpj' => '11222333000181',
            'role' => 'destinador',
            'email' => 'admin@recicla.test',
            '--hazardous-license' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('11.222.333/0001-81', $output);
        $this->assertMatchesRegularExpression('/Senha: \S{20,}/', $output);

        $partner = PartnerModel::query()->sole();
        $this->assertSame('destinador', $partner->role);
        $this->assertTrue((bool) $partner->hazardous_license);
        $this->assertSame($partner->id, UserModel::query()->where('email', 'admin@recicla.test')->value('partner_id'));

        preg_match('/Senha: (\S+)/', $output, $password);
        $this->postJson('/api/auth/tokens', [
            'email' => 'admin@recicla.test',
            'password' => $password[1],
            'device_name' => 'teste',
        ])->assertCreated();
    }

    #[Test]
    public function rejeita_cnpj_invalido(): void
    {
        $this->artisan(self::COMMAND, ['name' => 'A', 'cnpj' => '11.222.333/0001-82', 'role' => 'gerador', 'email' => 'a@a.test'])
            ->expectsOutputToContain('CNPJ inválido')
            ->assertFailed();

        $this->assertSame(0, PartnerModel::query()->count());
    }

    #[Test]
    public function rejeita_cnpj_ja_cadastrado(): void
    {
        $arguments = ['name' => 'A', 'cnpj' => '11222333000181', 'role' => 'gerador', 'email' => 'a@a.test'];
        $this->artisan(self::COMMAND, $arguments)->assertSuccessful();

        $this->artisan(self::COMMAND, [...$arguments, 'email' => 'b@a.test'])
            ->expectsOutputToContain('CNPJ 11.222.333/0001-81 já está cadastrado.')
            ->assertFailed();
    }

    #[Test]
    public function rejeita_papel_desconhecido(): void
    {
        $this->artisan(self::COMMAND, ['name' => 'A', 'cnpj' => '11222333000181', 'role' => 'fabricante', 'email' => 'a@a.test'])
            ->expectsOutputToContain('gerador, transportador, destinador')
            ->assertFailed();
    }

    #[Test]
    public function email_ja_usado_nao_deixa_empresa_sem_usuario(): void
    {
        $this->artisan(self::COMMAND, ['name' => 'A', 'cnpj' => '11222333000181', 'role' => 'gerador', 'email' => 'a@a.test'])
            ->assertSuccessful();

        $this->artisan(self::COMMAND, ['name' => 'B', 'cnpj' => '11444777000161', 'role' => 'transportador', 'email' => 'a@a.test'])
            ->expectsOutputToContain('a@a.test já está em uso')
            ->assertFailed();

        $this->assertSame(1, PartnerModel::query()->count());
    }
}
