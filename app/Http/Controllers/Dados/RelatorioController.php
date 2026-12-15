<?php

namespace App\Http\Controllers\Dados;

use App\Exportacao\Exportacao;
use App\Exportacao\Planilha;
use App\Http\Controllers\Controller;
use App\Models\Despesa;
use App\Relatorios\Relatorio;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Relatórios (/relatorios): tabela mês a mês por categoria, fornecedor, centro de
 * custo ou conta, e a mesma tabela em planilha. Os números saem de App\Relatorios\Relatorio.
 */
class RelatorioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Despesa::class);

        $relatorio = Relatorio::dosParametros($request->query());
        $meses = $relatorio->meses();
        $filtros = [
            'agrupar' => $relatorio->agrupar,
            'base' => $relatorio->base,
            'de' => $relatorio->de->format('Y-m'),
            'ate' => $relatorio->ate->format('Y-m'),
        ];

        return response()->json([
            'filtros' => $filtros,
            'titulo' => $relatorio->titulo(),
            'meses' => array_map(fn (CarbonImmutable $mes): array => [
                'valor' => $mes->format('Y-m'),
                'rotulo' => Relatorio::rotuloDoMes($mes),
            ], $meses),
            'linhas' => $relatorio->linhas(),
            'totais' => $relatorio->totaisPorMes(),
            'total' => $relatorio->total(),
            'media' => intdiv($relatorio->total(), max(1, count($meses))),
            'semValor' => $relatorio->semValor(),
            'exportar' => [
                'xlsx' => route('relatorios.exportar', [...$filtros, 'formato' => 'xlsx']),
                'csv' => route('relatorios.exportar', [...$filtros, 'formato' => 'csv']),
            ],
            'opcoes' => [
                'agrupamentos' => self::lista(Relatorio::AGRUPAMENTOS),
                'bases' => self::lista(Relatorio::BASES),
                'meses' => Relatorio::opcoesDeMes(),
                'maximoDeMeses' => Relatorio::MAXIMO_DE_MESES,
            ],
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Despesa::class);

        $relatorio = Relatorio::dosParametros($request->query());
        $formato = $request->query('formato') === 'csv' ? 'csv' : 'xlsx';

        Exportacao::registrar($request->user(), 'Relatório', $formato, count($relatorio->linhas()), $relatorio->recorte());

        $nome = sprintf('relatorio-%s-%s-%s-a-%s', $relatorio->base, $relatorio->agrupar, $relatorio->de->format('Y-m'), $relatorio->ate->format('Y-m'));

        return Planilha::baixar($nome, $formato, $relatorio->colunas(), $relatorio->linhasDaPlanilha());
    }

    /**
     * @param  array<string, string>  $opcoes
     * @return list<array{id: string, nome: string}>
     */
    private static function lista(array $opcoes): array
    {
        return array_map(fn (string $id, string $nome): array => ['id' => $id, 'nome' => $nome], array_keys($opcoes), $opcoes);
    }
}
