<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\PartnerRole;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private const TOKENS_URL = '/api/auth/tokens';

    private const ME_URL = '/api/me';

    #[Test]
    public function login_com_credenciais_validas_devolve_token_que_identifica_usuario_e_empresa(): void
    {
        $company = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);
        $this->userOf($company, 'gerador@exemplo.test', 'senha-forte-1234');

        $token = $this->postJson(self::TOKENS_URL, [
            'email' => 'gerador@exemplo.test',
            'password' => 'senha-forte-1234',
            'device_name' => 'teste',
        ])->assertCreated()->assertJsonStructure(['token', 'expires_at'])->json('token');

        $this->withToken($token)->getJson(self::ME_URL)
            ->assertOk()
            ->assertJsonPath('data.email', 'gerador@exemplo.test')
            ->assertJsonPath('data.company.id', $company->id)
            ->assertJsonPath('data.company.role', 'gerador')
            ->assertJsonPath('data.company.cnpj', '11.222.333/0001-81');
    }

    #[Test]
    public function login_com_senha_errada_retorna_422_sem_dizer_qual_campo_errou(): void
    {
        $this->userOf($this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator), 'gerador@exemplo.test');

        foreach ([['gerador@exemplo.test', 'senha-errada'], ['ninguem@exemplo.test', 'senha-de-teste-123']] as [$email, $password]) {
            $this->postJson(self::TOKENS_URL, ['email' => $email, 'password' => $password, 'device_name' => 'teste'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['email' => 'As credenciais informadas estão incorretas.']);
        }
    }

    #[Test]
    public function login_bloqueia_apos_cinco_tentativas_por_minuto(): void
    {
        foreach (range(1, 5) as $_) {
            $this->postJson(self::TOKENS_URL, ['email' => 'x@exemplo.test', 'password' => 'x', 'device_name' => 'teste'])
                ->assertUnprocessable();
        }

        $this->postJson(self::TOKENS_URL, ['email' => 'x@exemplo.test', 'password' => 'x', 'device_name' => 'teste'])
            ->assertTooManyRequests();
    }

    #[Test]
    public function rotas_protegidas_sem_token_retornam_401_em_json(): void
    {
        foreach (['/api/me', '/api/partners', '/api/manifests/qualquer', '/api/reports/emissions'] as $url) {
            // Sem o header Accept: application/json, de propósito.
            $this->get($url)
                ->assertUnauthorized()
                ->assertExactJson(['message' => 'Não autenticado.']);
        }
    }

    #[Test]
    public function fatores_de_emissao_continuam_publicos(): void
    {
        $this->getJson('/api/emission-factors')->assertOk();
    }

    #[Test]
    public function cadastro_de_empresa_saiu_da_api(): void
    {
        $this->actingAsCompany($this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator));

        $this->postJson('/api/partners', ['name' => 'X', 'cnpj' => '11444777000161', 'role' => 'transportador'])
            ->assertMethodNotAllowed();
    }

    #[Test]
    public function logout_revoga_o_token_atual(): void
    {
        $token = $this->login();

        $this->withToken($token)->deleteJson(self::TOKENS_URL.'/current')->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(self::ME_URL)->assertUnauthorized();
    }

    #[Test]
    public function token_expira_em_30_dias(): void
    {
        $token = $this->login();

        $this->travel(29)->days();
        $this->withToken($token)->getJson(self::ME_URL)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travel(2)->days();
        $this->withToken($token)->getJson(self::ME_URL)->assertUnauthorized();
    }

    #[Test]
    public function troca_de_senha_exige_a_senha_atual_e_minimo_de_12_caracteres(): void
    {
        $token = $this->login();

        $this->withToken($token)->putJson(self::ME_URL.'/password', [
            'current_password' => 'errada',
            'password' => 'nova-senha-forte-1',
            'password_confirmation' => 'nova-senha-forte-1',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->withToken($token)->putJson(self::ME_URL.'/password', [
            'current_password' => 'senha-de-teste-123',
            'password' => 'curta',
            'password_confirmation' => 'curta',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    #[Test]
    public function troca_de_senha_revoga_os_outros_tokens_e_mantem_o_atual(): void
    {
        $current = $this->login();
        $other = $this->login();

        $this->withToken($current)->putJson(self::ME_URL.'/password', [
            'current_password' => 'senha-de-teste-123',
            'password' => 'nova-senha-forte-1',
            'password_confirmation' => 'nova-senha-forte-1',
        ])->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson(self::ME_URL)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson(self::ME_URL)->assertOk();

        $this->postJson(self::TOKENS_URL, ['email' => 'gerador@exemplo.test', 'password' => 'nova-senha-forte-1', 'device_name' => 'teste'])
            ->assertCreated();
    }

    private function login(): string
    {
        $company = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);

        if (UserModel::query()->where('email', 'gerador@exemplo.test')->doesntExist()) {
            $this->userOf($company, 'gerador@exemplo.test');
        }

        return $this->postJson(self::TOKENS_URL, [
            'email' => 'gerador@exemplo.test',
            'password' => 'senha-de-teste-123',
            'device_name' => 'teste',
        ])->json('token');
    }
}
