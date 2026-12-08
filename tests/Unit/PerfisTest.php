<?php

namespace Tests\Unit;

use App\Support\Perfis;
use PHPUnit\Framework\TestCase;

class PerfisTest extends TestCase
{
    public function test_administrador_tem_todas_as_permissoes(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(Perfis::PERMISSOES), Perfis::mapa()[Perfis::ADMINISTRADOR]);
    }

    public function test_perfis_so_usam_permissoes_conhecidas(): void
    {
        foreach (Perfis::mapa() as $perfil => $permissoes) {
            $this->assertSame([], array_diff($permissoes, array_keys(Perfis::PERMISSOES)), $perfil);
        }
    }

    public function test_consulta_nao_altera_nada(): void
    {
        foreach (Perfis::mapa()[Perfis::CONSULTA] as $permissao) {
            $this->assertStringEndsWith('.ver', $permissao);
        }
    }

    public function test_aprovador_so_ve_e_aprova(): void
    {
        $this->assertEqualsCanonicalizing(['despesas.ver', 'despesas.aprovar'], Perfis::mapa()[Perfis::APROVADOR]);
    }

    public function test_financeiro_nasce_sem_aprovar(): void
    {
        $this->assertNotContains('despesas.aprovar', Perfis::mapa()[Perfis::FINANCEIRO]);
    }

    public function test_financeiro_importa_planilha_e_consulta_nao(): void
    {
        $this->assertContains('despesas.importar', Perfis::mapa()[Perfis::FINANCEIRO]);
        $this->assertNotContains('despesas.importar', Perfis::mapa()[Perfis::CONSULTA]);
        $this->assertNotContains('despesas.importar', Perfis::mapa()[Perfis::APROVADOR]);
    }

    public function test_todo_perfil_pronto_tem_descricao(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(Perfis::mapa()), array_keys(Perfis::descricoes()));
    }
}
