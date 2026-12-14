<?php

namespace App\Telas;

use App\Cadastros\TipoDeCadastro;
use App\Filament\Pages\Manual;
use App\Filament\Resources\Atividades\AtividadeResource;
use App\Filament\Resources\AuditoriaAcessos\AuditoriaAcessoResource;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Filament\Resources\Perfis\PerfilResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Integracao;
use App\Models\Recorrencia;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * As seções do sistema no menu das telas novas, só as que o perfil da pessoa
 * abre. As que ainda são do Filament levam a marca "tela antiga" e saem daqui
 * conforme forem refeitas. $atual: "inicio", "painel", "recorrencias", "faturas", "integracoes", "cadastros.{tipo}".
 */
final class Menu
{
    /**
     * @return array<string, list<array{rotulo: string, url: string, antiga: bool, atual: bool}>>
     */
    public static function secoes(string $atual = 'inicio'): array
    {
        $secoes = [
            'Financeiro' => [
                self::nova('Contas do mês', route('inicio'), $atual === 'inicio'),
                self::pode('Painel', Despesa::class, route('painel'), $atual === 'painel'),
                self::recurso('Lista de despesas', DespesaResource::class, 'lista'),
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
                self::recurso('Usuários', UserResource::class),
                self::recurso('Perfis e permissões', PerfilResource::class),
                self::pode('Integrações', Integracao::class, route('integracoes'), $atual === 'integracoes'),
                self::recurso('Trilha de ações', AtividadeResource::class),
                self::recurso('Trilha de acessos', AuditoriaAcessoResource::class),
            ],
            'Ajuda' => [
                self::pagina('Manual', Manual::class),
            ],
        ];

        return array_filter(array_map(fn (array $itens): array => array_values(array_filter($itens)), $secoes));
    }

    /**
     * @return array{rotulo: string, url: string, antiga: bool, atual: bool}
     */
    private static function nova(string $rotulo, string $url, bool $atual): array
    {
        return ['rotulo' => $rotulo, 'url' => $url, 'antiga' => false, 'atual' => $atual];
    }

    /**
     * Tela nova de quem pode ver os registros do model (policy viewAny).
     *
     * @param  class-string<Model>  $model
     * @return ?array{rotulo: string, url: string, antiga: bool, atual: bool}
     */
    private static function pode(string $rotulo, string $model, string $url, bool $atual): ?array
    {
        return Gate::allows('viewAny', $model) ? self::nova($rotulo, $url, $atual) : null;
    }

    /**
     * @return array{rotulo: string, url: string, antiga: bool, atual: bool}
     */
    private static function antiga(string $rotulo, string $url): array
    {
        return ['rotulo' => $rotulo, 'url' => $url, 'antiga' => true, 'atual' => false];
    }

    /**
     * @param  class-string<resource>  $recurso
     * @return ?array{rotulo: string, url: string, antiga: bool, atual: bool}
     */
    private static function recurso(string $rotulo, string $recurso, string $pagina = 'index'): ?array
    {
        return $recurso::canViewAny() ? self::antiga($rotulo, $recurso::getUrl($pagina)) : null;
    }

    /**
     * @param  class-string<Page>  $pagina
     * @return ?array{rotulo: string, url: string, antiga: bool, atual: bool}
     */
    private static function pagina(string $rotulo, string $pagina): ?array
    {
        return $pagina::canAccess() ? self::antiga($rotulo, $pagina::getUrl()) : null;
    }
}
