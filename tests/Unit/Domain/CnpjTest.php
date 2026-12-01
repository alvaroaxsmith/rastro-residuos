<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Partner\Cnpj;
use App\Domain\Shared\DomainRuleViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CnpjTest extends TestCase
{
    #[Test]
    public function aceita_cnpj_numerico_com_ou_sem_mascara(): void
    {
        $this->assertSame('11222333000181', Cnpj::fromString('11.222.333/0001-81')->value);
        $this->assertSame('11222333000181', Cnpj::fromString('11222333000181')->value);
    }

    #[Test]
    public function aceita_cnpj_alfanumerico_do_exemplo_da_receita(): void
    {
        $cnpj = Cnpj::fromString('12.abc.345/01de-35');

        $this->assertSame('12ABC34501DE35', $cnpj->value);
        $this->assertSame('12.ABC.345/01DE-35', $cnpj->formatted());
    }

    #[Test]
    #[DataProvider('invalidos')]
    public function rejeita_cnpj_invalido(string $cnpj): void
    {
        $this->expectException(DomainRuleViolationException::class);

        Cnpj::fromString($cnpj);
    }

    public static function invalidos(): array
    {
        return [
            'dígito verificador errado' => ['11.222.333/0001-82'],
            'sequência repetida' => ['00.000.000/0000-00'],
            'curto demais' => ['1122233300018'],
            'DV com letra' => ['12ABC34501DE3A'],
            'vazio' => [''],
        ];
    }
}
