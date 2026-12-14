<?php

namespace App\Http\Controllers\Dados;

use App\Despesas\DespesaNaTela;
use App\Enums\SituacaoImportacao;
use App\Http\Controllers\Controller;
use App\Http\Requests\DespesaRequest;
use App\Integracoes\ImportadorDeValor;
use App\Models\ContaPagamento;
use App\Models\Despesa;
use App\Models\Importacao;
use App\Support\Arquivos;
use App\Support\Dinheiro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ações da tela do mês sobre uma despesa. Cada uma confere a policy e chama a
 * regra do model; OperacaoInvalida vira 422 com a mensagem (bootstrap/app.php).
 */
class DespesaController extends Controller
{
    public function store(DespesaRequest $request): JsonResponse
    {
        $despesa = Despesa::create($request->dados());

        return $this->resposta($request, $despesa, 201);
    }

    public function update(DespesaRequest $request, Despesa $despesa): JsonResponse
    {
        $despesa->update($request->dados());

        return $this->resposta($request, $despesa);
    }

    public function pagar(Request $request, Despesa $despesa): JsonResponse
    {
        $this->authorize('registrarPagamento', $despesa);

        $v = $request->validate([
            'pagoEm' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'valor' => ['required', 'integer', 'min:1', 'max:99999999999'],
            'contaPagamentoId' => ['nullable', 'integer', Rule::exists(ContaPagamento::class, 'id')->where('ativo', true)],
            'comprovante' => ['required', 'file', 'mimetypes:'.implode(',', Arquivos::TIPOS_ACEITOS), 'max:'.Arquivos::TAMANHO_MAXIMO],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ], [
            'pagoEm.before_or_equal' => 'A data do pagamento não pode ser no futuro.',
            'pagoEm.*' => 'Informe a data do pagamento.',
            'valor.*' => 'Informe o valor pago, maior que zero.',
            'contaPagamentoId.exists' => 'Conta de pagamento não encontrada ou desativada.',
            'comprovante.required' => 'Anexe o comprovante do pagamento.',
            'comprovante.mimetypes' => 'Comprovante em formato não aceito. Use PDF, imagem, XML ou planilha.',
            'comprovante.max' => 'O comprovante pode ter até 10 MB.',
        ]);

        $arquivo = $request->file('comprovante');

        $despesa->registrarPagamento([
            'pago_em' => $v['pagoEm'],
            'valor_centavos' => (int) $v['valor'],
            'conta_pagamento_id' => isset($v['contaPagamentoId']) ? (int) $v['contaPagamentoId'] : null,
            'comprovante' => $arquivo->store(Arquivos::DIRETORIO_COMPROVANTES, config('filament.default_filesystem_disk')),
            'nome_comprovante' => $arquivo->getClientOriginalName(),
            'observacoes' => $v['observacoes'] ?? null,
        ]);

        return $this->resposta($request, $despesa);
    }

    public function estornar(Request $request, Despesa $despesa): JsonResponse
    {
        $this->authorize('estornarPagamento', $despesa);
        $despesa->estornarPagamento($this->motivo($request));

        return $this->resposta($request, $despesa);
    }

    public function cancelar(Request $request, Despesa $despesa): JsonResponse
    {
        $this->authorize('cancelar', $despesa);
        $despesa->cancelar($this->motivo($request));

        return $this->resposta($request, $despesa);
    }

    public function aprovar(Request $request, Despesa $despesa): JsonResponse
    {
        $this->authorize('aprovar', $despesa);
        $despesa->aprovar();

        return $this->resposta($request, $despesa);
    }

    public function recusar(Request $request, Despesa $despesa): JsonResponse
    {
        $this->authorize('recusar', $despesa);
        $despesa->recusar($this->motivo($request));

        return $this->resposta($request, $despesa);
    }

    /**
     * Abre um anexo: link temporário para o arquivo privado.
     */
    public function anexo(Despesa $despesa, int $indice): RedirectResponse
    {
        $this->authorize('view', $despesa);
        $caminho = array_values($despesa->anexos ?? [])[$indice] ?? abort(404);

        return redirect()->away(Arquivos::link($caminho));
    }

    /**
     * Busca o valor do mês na integração de origem (CloudTalk...) e grava na despesa.
     */
    public function importarValor(Request $request, Despesa $despesa, ImportadorDeValor $importador): JsonResponse
    {
        $this->authorize('importarValor', $despesa);

        $importacao = $importador->importar($despesa, $request->user()->getKey());

        return response()->json([
            ...$this->dadosDaResposta($request, $despesa),
            'importacao' => self::importacao($importacao->load('executor')),
        ]);
    }

    /**
     * As tentativas de buscar o valor desta despesa na integração (só inclusão).
     */
    public function importacoes(Despesa $despesa): JsonResponse
    {
        $this->authorize('view', $despesa);

        return response()->json([
            'importacoes' => $despesa->importacoes()->with('executor')->latest('id')->get()
                ->map(fn (Importacao $importacao): array => self::importacao($importacao))
                ->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function importacao(Importacao $importacao): array
    {
        $detalhes = $importacao->detalhes ?? [];
        $composicao = null;

        if (isset($detalhes['licencas_centavos'], $detalhes['custo_ligacoes_centavos'])) {
            $ligacoes = (int) ($detalhes['ligacoes'] ?? 0);
            $composicao = sprintf(
                'Licenças %s + %d %s %s',
                Dinheiro::formatar((int) $detalhes['licencas_centavos'], false),
                $ligacoes,
                $ligacoes === 1 ? 'ligação' : 'ligações',
                Dinheiro::formatar((int) $detalhes['custo_ligacoes_centavos'], false),
            );
        }

        $acrescimo = (float) $importacao->acrescimo_percentual;

        return [
            'id' => $importacao->id,
            'quando' => $importacao->created_at?->format('d/m/Y H:i'),
            'por' => $importacao->executor?->name ?? 'Automática',
            'sucesso' => $importacao->situacao === SituacaoImportacao::Sucesso,
            'situacaoRotulo' => $importacao->situacao->rotulo(),
            'valorOriginal' => $importacao->valor_original_centavos === null ? null
                : $importacao->moeda.' '.Dinheiro::formatar($importacao->valor_original_centavos, false),
            'composicao' => $composicao,
            'cotacao' => $importacao->cotacao === null ? null
                : 'R$ '.number_format((float) $importacao->cotacao, 4, ',', '.')
                    .($importacao->data_cotacao ? ' (PTAX '.$importacao->data_cotacao->format('d/m/Y')
                        .($acrescimo > 0 ? ' + '.number_format($acrescimo, 2, ',', '.').'%' : '').')' : ''),
            'valor' => $importacao->valor_centavos,
            'erro' => $importacao->erro,
        ];
    }

    private function motivo(Request $request): string
    {
        return $request->validate(
            ['motivo' => ['required', 'string', 'max:1000']],
            ['motivo.*' => 'Informe o motivo.'],
        )['motivo'];
    }

    private function resposta(Request $request, Despesa $despesa, int $status = 200): JsonResponse
    {
        return response()->json($this->dadosDaResposta($request, $despesa), $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosDaResposta(Request $request, Despesa $despesa): array
    {
        $despesa->refresh()->load(['fornecedor', 'centroCusto', 'recorrencia', 'pagamentoValido']);

        return DespesaNaTela::dados($despesa, $request->user());
    }
}
