<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Despesas\DespesaResource;
use App\Filament\Resources\Faturas\FaturaRecebidaResource;
use App\Painel\Resumo;
use App\Support\Dinheiro;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class IndicadoresDoPainel extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()?->can('despesas.ver') ?? false;
    }

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $resumo = Resumo::dosFiltros($this->pageFilters);
        $mes = Resumo::nomeDoMes($resumo->mes);
        $aPagar = $resumo->aPagar();
        $atrasadas = $resumo->atrasadas();
        $vencendo = $resumo->vencendo();
        $gasto = $resumo->gastoNaCompetencia();
        $anterior = $resumo->gastoNaCompetencia($resumo->mes->subMonth())['total'];
        $aguardando = $resumo->aguardandoValor();
        $faturas = $resumo->faturasParaConferir();

        return [
            Stat::make('A pagar', Dinheiro::formatar($aPagar['total']))
                ->description(self::despesas($aPagar['quantidade']).' em aberto, vencidas ou não'),

            Stat::make('Atrasadas', Dinheiro::formatar($atrasadas['total']))
                ->description($atrasadas['quantidade'] > 0 ? self::despesas($atrasadas['quantidade']).' com vencimento passado' : 'Nenhuma despesa atrasada')
                ->descriptionIcon($atrasadas['quantidade'] > 0 ? Heroicon::ExclamationTriangle : Heroicon::CheckCircle)
                ->color($atrasadas['quantidade'] > 0 ? 'danger' : 'gray')
                ->url($atrasadas['quantidade'] > 0 ? DespesaResource::getUrl('lista', ['tab' => 'atrasadas']) : null),

            Stat::make('Vencem em 7 dias', Dinheiro::formatar($vencendo['total']))
                ->description(self::despesas($vencendo['quantidade']).' até '.today()->addDays(7)->format('d/m')),

            Stat::make("Gasto em {$mes}", Dinheiro::formatar($gasto['total']))
                ->description(self::comparacao($gasto['total'], $anterior).($gasto['sem_valor'] > 0 ? ' · '.self::despesas($gasto['sem_valor']).' sem valor ainda' : '')),

            Stat::make("Pago em {$mes}", Dinheiro::formatar($resumo->pagoNoMes()))
                ->description('Pela data do pagamento, sem estornos'),

            Stat::make('Pendências', (string) ($aguardando + $faturas))
                ->description(self::despesas($aguardando).' aguardando valor · '.($faturas === 1 ? '1 fatura' : "{$faturas} faturas").' para conferir')
                ->url($faturas > 0 ? FaturaRecebidaResource::getUrl('index') : null),
        ];
    }

    private static function despesas(int $quantidade): string
    {
        return $quantidade === 1 ? '1 despesa' : "{$quantidade} despesas";
    }

    /**
     * "12% a mais que o mês anterior", sem cor: gastar mais não é bom nem ruim por si.
     */
    private static function comparacao(int $atual, int $anterior): string
    {
        if ($anterior === 0) {
            return 'Sem gasto no mês anterior para comparar';
        }

        $variacao = (int) round(($atual - $anterior) / $anterior * 100);

        return match (true) {
            $variacao > 0 => "{$variacao}% a mais que o mês anterior",
            $variacao < 0 => abs($variacao).'% a menos que o mês anterior',
            default => 'Igual ao mês anterior',
        };
    }
}
