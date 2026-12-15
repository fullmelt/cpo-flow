<?php

namespace App\Providers\Filament;

use App\Cadastros\TipoDeCadastro;
use App\Filament\Avatares\IniciaisLocais;
use App\Http\Middleware\Autenticar;
use App\Http\Middleware\ExigirDoisFatores;
use App\Models\AuditoriaAcesso;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Integracao;
use App\Models\Perfil;
use App\Models\Recorrencia;
use App\Models\User;
use App\Support\Cores;
use Filament\Actions\Action;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Spatie\Activitylog\Models\Activity;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('antigo')
            ->brandName('CPO Flow')
            // Login, 2FA, esqueci a senha e Minha conta são telas novas (routes/web.php,
            // App\Http\Controllers\Acesso); o painel só divide a sessão com elas.
            ->userMenuItems([
                Action::make('conta')
                    ->label('Minha conta')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->url(fn (): string => route('conta')),
            ])
            ->colors([
                'primary' => Cores::azul(),
                'gray' => Cores::cinza(),
                'info' => Color::Sky,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Red,
            ])
            ->darkMode()
            ->defaultAvatarProvider(IniciaisLocais::class)
            // O menu começa recolhido, só com os ícones; o botão no canto esquerdo do topo abre e fecha.
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('16rem')
            ->collapsedSidebarWidth('4.25rem')
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament.menu-escondido')->render())
            // Visual do sistema (cartões, tabelas, etiquetas e abas): public/css/cpo-visual.css.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.visual')->render())
            ->unsavedChangesAlerts()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            // Telas que já são as novas (fora do Filament, em routes/web.php).
            ->navigationItems([
                NavigationItem::make('Contas do mês')
                    ->url(fn (): string => route('inicio'))
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->group('Financeiro')
                    ->sort(-10),
                NavigationItem::make('Painel')
                    ->url(fn (): string => route('painel'))
                    ->icon(Heroicon::OutlinedChartBar)
                    ->group('Financeiro')
                    ->sort(-9)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', Despesa::class)),
                NavigationItem::make('Lista de despesas')
                    ->url(fn (): string => route('despesas'))
                    ->icon(Heroicon::OutlinedReceiptPercent)
                    ->group('Financeiro')
                    ->sort(1)
                    ->badge(fn (): ?string => ($n = Despesa::query()->atrasadas()->count()) > 0 ? (string) $n : null, 'danger')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', Despesa::class)),
                NavigationItem::make('Recorrências')
                    ->url(fn (): string => route('recorrencias'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->group('Financeiro')
                    ->sort(3)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', Recorrencia::class)),
                NavigationItem::make('Faturas recebidas')
                    ->url(fn (): string => route('faturas'))
                    ->icon(Heroicon::OutlinedInboxArrowDown)
                    ->group('Financeiro')
                    ->sort(4)
                    ->badge(fn (): ?string => ($n = FaturaRecebida::query()->pendentes()->count()) > 0 ? (string) $n : null, 'warning')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', FaturaRecebida::class)),
                NavigationItem::make('Usuários')
                    ->url(fn (): string => route('usuarios'))
                    ->icon(Heroicon::OutlinedUsers)
                    ->group('Administração')
                    ->sort(1)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', User::class)),
                NavigationItem::make('Perfis e permissões')
                    ->url(fn (): string => route('perfis'))
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->group('Administração')
                    ->sort(2)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', Perfil::class)),
                NavigationItem::make('Integrações')
                    ->url(fn (): string => route('integracoes'))
                    ->icon(Heroicon::OutlinedPuzzlePiece)
                    ->group('Administração')
                    ->sort(3)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', Integracao::class)),
                NavigationItem::make('Trilha de acessos')
                    ->url(fn (): string => route('auditoria.acessos'))
                    ->icon(Heroicon::OutlinedFingerPrint)
                    ->group('Administração')
                    ->sort(4)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', AuditoriaAcesso::class)),
                NavigationItem::make('Trilha de ações')
                    ->url(fn (): string => route('auditoria.acoes'))
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->group('Administração')
                    ->sort(5)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', Activity::class)),
                NavigationItem::make('Manual')
                    ->url(fn (): string => route('manual'))
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->group('Ajuda')
                    ->sort(1),
                ...array_map(fn (TipoDeCadastro $tipo): NavigationItem => NavigationItem::make($tipo->titulo())
                    ->url(fn (): string => route('cadastros', $tipo->value))
                    ->icon(match ($tipo) {
                        TipoDeCadastro::Fornecedores => Heroicon::OutlinedBuildingStorefront,
                        TipoDeCadastro::Categorias => Heroicon::OutlinedTag,
                        TipoDeCadastro::CentrosDeCusto => Heroicon::OutlinedSquares2x2,
                        TipoDeCadastro::ContasDePagamento => Heroicon::OutlinedBuildingLibrary,
                    })
                    ->group('Cadastros')
                    ->sort(array_search($tipo, TipoDeCadastro::cases(), true))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('viewAny', $tipo->model())), TipoDeCadastro::cases()),
            ])
            ->navigationGroups([
                'Financeiro',
                'Cadastros',
                'Administração',
                'Ajuda',
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                // Authenticate do Filament + encerramento da sessão de quem foi desativado.
                Autenticar::class,
                // 2FA obrigatório: sem ele, só a tela de configurar (/configurar-2fa).
                ExigirDoisFatores::class,
            ]);
    }
}
