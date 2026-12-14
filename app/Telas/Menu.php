<?php

namespace App\Telas;

use App\Filament\Pages\Manual;
use App\Filament\Pages\Painel;
use App\Filament\Resources\Atividades\AtividadeResource;
use App\Filament\Resources\AuditoriaAcessos\AuditoriaAcessoResource;
use App\Filament\Resources\Categorias\CategoriaResource;
use App\Filament\Resources\CentrosCusto\CentroCustoResource;
use App\Filament\Resources\ContasPagamento\ContaPagamentoResource;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Filament\Resources\Despesas\Pages\ImportarDespesas;
use App\Filament\Resources\Faturas\FaturaRecebidaResource;
use App\Filament\Resources\Fornecedores\FornecedorResource;
use App\Filament\Resources\Integracoes\IntegracaoResource;
use App\Filament\Resources\Perfis\PerfilResource;
use App\Filament\Resources\Recorrencias\RecorrenciaResource;
use App\Filament\Resources\Users\UserResource;
use Filament\Pages\Page;
use Filament\Resources\Resource;

/**
 * As seções do sistema no menu das telas novas, só as que o perfil da pessoa
 * abre. As que ainda são do Filament levam a marca "tela antiga" e saem daqui
 * conforme forem refeitas.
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
                self::pagina('Painel', Painel::class),
                self::recurso('Lista de despesas', DespesaResource::class, 'lista'),
                self::recurso('Recorrências', RecorrenciaResource::class),
                self::recurso('Faturas recebidas', FaturaRecebidaResource::class),
                ImportarDespesas::canAccess() ? self::antiga('Importar planilha', DespesaResource::getUrl('importar')) : null,
            ],
            'Cadastros' => [
                self::recurso('Fornecedores', FornecedorResource::class),
                self::recurso('Categorias', CategoriaResource::class),
                self::recurso('Centros de custo', CentroCustoResource::class),
                self::recurso('Contas de pagamento', ContaPagamentoResource::class),
            ],
            'Administração' => [
                self::recurso('Usuários', UserResource::class),
                self::recurso('Perfis e permissões', PerfilResource::class),
                self::recurso('Integrações', IntegracaoResource::class),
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
