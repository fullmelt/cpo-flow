<?php

namespace App\Filament\Graficos;

use App\Painel\Resumo;
use App\Support\Cores;
use App\Support\Dinheiro;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\HtmlString;

/**
 * Gráfico de barras de uma série só, em reais, ligado aos filtros do painel.
 *
 * Os valores vão em centavos e são formatados no navegador. Uma cor só (o azul da marca):
 * a série é uma grandeza, sem legenda. Para leitor de tela, a mesma informação vai
 * em uma tabela escondida.
 */
abstract class GraficoEmReais extends ChartWidget
{
    use InteractsWithPageFilters;

    protected ?string $maxHeight = '300px';

    /** Barras deitadas (categorias com nome comprido) ou em pé (meses). */
    protected bool $deitado = true;

    /**
     * Rótulo => centavos, na ordem em que as barras aparecem.
     *
     * @return array<string, int>
     */
    abstract protected function valores(Resumo $resumo): array;

    protected function resumo(): Resumo
    {
        return Resumo::dosFiltros($this->pageFilters);
    }

    public static function canView(): bool
    {
        return auth()->user()?->can('despesas.ver') ?? false;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $valores = $this->valores($this->resumo());

        if (array_sum($valores) === 0) {
            return [];
        }

        return [
            'datasets' => [[
                'label' => 'Gasto',
                'data' => array_values($valores),
                // Azul da marca (600): passa no contraste com o fundo claro e com o escuro.
                'backgroundColor' => Cores::azul()[600],
                'hoverBackgroundColor' => Cores::azul()[700],
                'borderRadius' => 4,
                'borderSkipped' => 'start',
                'borderWidth' => 0,
                'maxBarThickness' => 32,
            ]],
            'labels' => array_keys($valores),
        ];
    }

    public function getEmptyStateHeading(): string
    {
        return 'Nenhum gasto no período';
    }

    protected function getOptions(): RawJs
    {
        $eixoValor = $this->deitado ? 'x' : 'y';
        $eixoNome = $this->deitado ? 'y' : 'x';
        $indice = $this->deitado ? 'y' : 'x';

        return RawJs::make(<<<JS
            {
                indexAxis: '{$indice}',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (contexto) => (contexto.raw / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }),
                        },
                    },
                },
                scales: {
                    {$eixoValor}: {
                        beginAtZero: true,
                        border: { display: false },
                        ticks: {
                            maxTicksLimit: 5,
                            callback: (valor) => (valor / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', notation: 'compact', maximumFractionDigits: 1 }),
                        },
                    },
                    {$eixoNome}: { grid: { display: false } },
                },
            }
            JS);
    }

    public function getChartAssistiveContent(): HtmlString
    {
        $linhas = '';

        foreach ($this->valores($this->resumo()) as $rotulo => $centavos) {
            $linhas .= '<tr><th scope="row">'.e($rotulo).'</th><td>'.e(Dinheiro::formatar($centavos)).'</td></tr>';
        }

        return new HtmlString('<table><caption>'.e((string) $this->getHeading()).'</caption><tbody>'.$linhas.'</tbody></table>');
    }
}
