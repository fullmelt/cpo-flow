<?php

namespace App\Telas;

use App\Aprovacao\FilaDeAprovacoes;
use App\Cadastros\TipoDeCadastro;
use App\Models\AuditoriaAcesso;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Integracao;
use App\Models\Perfil;
use App\Models\Recorrencia;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Models\Activity;

/**
 * As seções do sistema no menu das telas novas, só as que o perfil da pessoa
 * abre. $atual: "inicio", "painel", "despesas", "aprovacoes", "recorrencias", "faturas", "integracoes", "usuarios", "perfis",
 * "relatorios", "auditoria.acoes", "auditoria.acessos", "manual", "cadastros.{tipo}".
 */
final class Menu
{
    /**
     * @return array<string, list<array{rotulo: string, url: string, atual: bool, contagem?: int}>>
     */
    public static function secoes(string $atual = 'inicio'): array
    {
        $secoes = [
            'Financeiro' => [
                self::nova('Contas do mês', route('inicio'), $atual === 'inicio'),
                self::pode('Painel', Despesa::class, route('painel'), $atual === 'painel'),
                self::pode('Lista de despesas', Despesa::class, route('despesas'), $atual === 'despesas'),
                Gate::allows('despesas.aprovar') ? self::nova('Aprovações', route('aprovacoes'), $atual === 'aprovacoes', FilaDeAprovacoes::quantasPara(auth()->user())) : null,
                self::pode('Relatórios', Despesa::class, route('relatorios'), $atual === 'relatorios'),
                self::pode('Recorrências', Recorrencia::class, route('recorrencias'), $atual === 'recorrencias'),
                self::pode('Faturas recebidas', FaturaRecebida::class, route('faturas'), $atual === 'faturas'),
                Gate::allows('importar', Despesa::class) ? self::nova('Importar planilha', route('importar-planilha'), $atual === 'importar-planilha') : null,
            ],
            'Cadastros' => [
                ...array_map(fn (TipoDeCadastro $tipo): ?array => self::pode(
                    $tipo->titulo(),
                    $tipo->model(),
                    route('cadastros', $tipo->value),
                    $atual === "cadastros.{$tipo->value}",
                ), TipoDeCadastro::cases()),
            ],
            'Administração' => [
                self::pode('Usuários', User::class, route('usuarios'), $atual === 'usuarios'),
                self::pode('Perfis e permissões', Perfil::class, route('perfis'), $atual === 'perfis'),
                self::pode('Integrações', Integracao::class, route('integracoes'), $atual === 'integracoes'),
                self::pode('Trilha de ações', Activity::class, route('auditoria.acoes'), $atual === 'auditoria.acoes'),
                self::pode('Trilha de acessos', AuditoriaAcesso::class, route('auditoria.acessos'), $atual === 'auditoria.acessos'),
            ],
            'Ajuda' => [
                self::nova('Manual', route('manual'), $atual === 'manual'),
            ],
        ];

        return array_filter(array_map(fn (array $itens): array => array_values(array_filter($itens)), $secoes));
    }

    /**
     * @return array{rotulo: string, url: string, atual: bool, contagem?: int}
     */
    private static function nova(string $rotulo, string $url, bool $atual, ?int $contagem = null): array
    {
        return ['rotulo' => $rotulo, 'url' => $url, 'atual' => $atual, ...($contagem ? ['contagem' => $contagem] : [])];
    }

    /**
     * Tela nova de quem pode ver os registros do model (policy viewAny).
     *
     * @param  class-string<Model>  $model
     * @return ?array{rotulo: string, url: string, atual: bool}
     */
    private static function pode(string $rotulo, string $model, string $url, bool $atual): ?array
    {
        return Gate::allows('viewAny', $model) ? self::nova($rotulo, $url, $atual) : null;
    }
}
