<?php

namespace App\Planilhas;

use App\Enums\SituacaoDespesa;
use App\Exceptions\OperacaoInvalida;
use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\PlanilhaImportada;
use App\Models\User;
use App\Support\Documento;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Importa despesas de uma planilha em dois passos. analisar() interpreta cada
 * linha e mostra o que vai acontecer, sem gravar nada. importar() faz a mesma
 * análise e grava, numa transação só, as linhas sem erro que ainda não existem
 * no sistema, cadastrando fornecedores, categorias, centros de custo e contas
 * que faltarem. Linha com "Pago em" entra já paga, sem passar pela aprovação
 * (o pagamento aconteceu fora do sistema); as demais seguem a regra de aprovação.
 */
final class ImportadorDePlanilha
{
    /**
     * @param  array<string, ?int>  $mapeamento  campo => índice da coluna
     */
    public function analisar(Planilha $planilha, array $mapeamento, ?int $categoriaPadrao, User $usuario): Previa
    {
        $this->conferirMapeamento($mapeamento, $categoriaPadrao);

        $cadastros = new Cadastros(criar: false);
        $podePagar = $usuario->can('pagamentos.registrar');
        $linhas = [];

        foreach ($planilha->linhas as $dados) {
            $celula = function (Campo $campo) use ($mapeamento, $dados): mixed {
                $indice = $mapeamento[$campo->value] ?? null;

                return $indice === null ? null : ($dados['valores'][$indice] ?? null);
            };

            $linhas[] = $this->interpretar($dados['numero'], $celula, $cadastros, $categoriaPadrao, $podePagar);
        }

        $this->marcarRepetidas($linhas);

        // Cadastros novos, só das linhas que vão entrar.
        foreach ($linhas as $linha) {
            if ($linha->entra()) {
                $this->vincularCadastros($linha, $cadastros);
            }
        }

        return new Previa($linhas, $cadastros->novos());
    }

    /**
     * @param  array<string, ?int>  $mapeamento
     */
    public function importar(
        Planilha $planilha,
        array $mapeamento,
        ?int $categoriaPadrao,
        User $usuario,
        string $nomeArquivo,
        ?string $arquivo = null,
    ): PlanilhaImportada {
        $trava = Cache::lock('importar-planilha', 600);

        if (! $trava->get()) {
            throw new OperacaoInvalida('Outra planilha está sendo importada agora. Espere terminar e tente de novo.');
        }

        try {
            @set_time_limit(600);

            $previa = $this->analisar($planilha, $mapeamento, $categoriaPadrao, $usuario);

            if ($previa->quantasEntram() === 0) {
                throw new OperacaoInvalida('Nenhuma linha desta planilha pode ser importada. Corrija o que a prévia aponta e envie de novo.');
            }

            return DB::transaction(function () use ($previa, $categoriaPadrao, $nomeArquivo, $arquivo): PlanilhaImportada {
                $registro = PlanilhaImportada::create([
                    'nome_arquivo' => mb_substr($nomeArquivo, 0, 255),
                    'arquivo' => $arquivo,
                    'linhas' => count($previa->linhas),
                    'despesas_criadas' => $previa->quantasEntram(),
                    'despesas_pagas' => $previa->quantasPagas(),
                    'linhas_ignoradas' => count($previa->queFicamDeFora()),
                    'cadastros_criados' => array_filter(array_map('count', $previa->novos)) ?: null,
                    'ignoradas' => array_map(
                        fn (LinhaDaPlanilha $linha): array => ['linha' => $linha->numero, 'motivo' => (string) $linha->motivo()],
                        $previa->queFicamDeFora(),
                    ) ?: null,
                ]);

                $cadastros = new Cadastros(criar: true);

                foreach ($previa->queEntram() as $linha) {
                    $this->gravar($linha, $registro, $cadastros, $categoriaPadrao);
                }

                return $registro;
            });
        } finally {
            $trava->release();
        }
    }

    /**
     * @param  array<string, ?int>  $mapeamento
     */
    private function conferirMapeamento(array $mapeamento, ?int $categoriaPadrao): void
    {
        foreach (Campo::cases() as $campo) {
            if ($campo->obrigatorio() && ($mapeamento[$campo->value] ?? null) === null) {
                throw new OperacaoInvalida("Escolha a coluna de \"{$campo->rotulo()}\".");
            }
        }

        if ($categoriaPadrao !== null && ! Categoria::query()->whereKey($categoriaPadrao)->exists()) {
            throw new OperacaoInvalida('A categoria escolhida para as linhas sem categoria não existe mais.');
        }
    }

    /**
     * @param  Closure(Campo): mixed  $celula
     */
    private function interpretar(int $numero, Closure $celula, Cadastros $cadastros, ?int $categoriaPadrao, bool $podePagar): LinhaDaPlanilha
    {
        $linha = new LinhaDaPlanilha($numero);

        // Lê uma célula; se não entender, anota o erro e segue com as outras.
        $ler = function (Campo $campo, Closure $conversao) use ($linha, $celula): mixed {
            try {
                return $conversao($celula($campo));
            } catch (InvalidArgumentException $erro) {
                $linha->erros[] = "{$campo->rotulo()}: {$erro->getMessage()}.";

                return null;
            }
        };

        $linha->descricao = Valores::texto($celula(Campo::Descricao));
        $linha->fornecedor = Valores::texto($celula(Campo::Fornecedor));
        $linha->documento = Valores::texto($celula(Campo::Documento));
        $linha->categoria = Valores::texto($celula(Campo::Categoria));
        $linha->centroCusto = Valores::texto($celula(Campo::CentroCusto));
        $linha->numeroDocumento = Valores::texto($celula(Campo::NumeroDocumento));
        $linha->observacoes = Valores::texto($celula(Campo::Observacoes));
        $linha->conta = Valores::texto($celula(Campo::Conta));
        $linha->valorCentavos = $ler(Campo::Valor, Valores::centavos(...));
        $linha->vencimento = $ler(Campo::Vencimento, Valores::data(...));
        $linha->competencia = $ler(Campo::Competencia, Valores::mes(...));
        $linha->pagoEm = $ler(Campo::PagoEm, Valores::data(...));
        $linha->valorPagoCentavos = $ler(Campo::ValorPago, Valores::centavos(...));

        if ($linha->descricao === null) {
            $linha->erros[] = 'Falta a descrição.';
        } elseif (mb_strlen($linha->descricao) > 255) {
            $linha->erros[] = 'A descrição passa de 255 caracteres.';
        }

        if ($linha->vencimento === null && Valores::texto($celula(Campo::Vencimento)) === null) {
            $linha->erros[] = 'Falta o vencimento.';
        }

        if ($linha->valorCentavos !== null && $linha->valorCentavos <= 0) {
            $linha->erros[] = 'O valor precisa ser maior que zero.';
        }

        if ($linha->numeroDocumento !== null && mb_strlen($linha->numeroDocumento) > 60) {
            $linha->erros[] = 'O nº do documento passa de 60 caracteres.';
        }

        if ($linha->documento !== null && ! Documento::valido($linha->documento)) {
            $linha->avisos[] = "CNPJ/CPF \"{$linha->documento}\" inválido: não será usado.";
            $linha->documento = null;
        }

        if ($linha->categoria !== null) {
            try {
                $cadastros->conferirCategoria($linha->categoria);
            } catch (InvalidArgumentException $erro) {
                $linha->erros[] = 'Categoria: '.$erro->getMessage();
            }
        } elseif ($categoriaPadrao === null) {
            $linha->erros[] = 'Falta a categoria.';
        }

        $this->interpretarPagamento($linha, $podePagar);

        return $linha;
    }

    private function interpretarPagamento(LinhaDaPlanilha $linha, bool $podePagar): void
    {
        if ($linha->pagoEm === null) {
            if ($linha->valorPagoCentavos !== null || $linha->conta !== null) {
                $linha->avisos[] = 'Sem "Pago em": valor pago e conta foram ignorados e a despesa entra em aberto.';
                $linha->valorPagoCentavos = null;
                $linha->conta = null;
            }

            return;
        }

        if (! $podePagar) {
            $linha->erros[] = 'Seu perfil não registra pagamentos. Deixe "Pago em" em branco ou peça a quem registra.';
        }

        if ($linha->pagoEm->isAfter(today())) {
            $linha->erros[] = 'A data de pagamento está no futuro.';
        }

        if ($linha->valorCentavos === null) {
            $linha->erros[] = 'Despesa paga precisa de valor.';
        }

        if ($linha->valorPagoCentavos !== null && $linha->valorPagoCentavos <= 0) {
            $linha->erros[] = 'O valor pago precisa ser maior que zero.';
        }
    }

    /**
     * Linha igual a uma despesa que já está no sistema fica de fora (importar a
     * mesma planilha duas vezes não duplica nada). Igual a outra linha da
     * planilha só ganha um aviso: duas cobranças iguais podem existir.
     *
     * @param  list<LinhaDaPlanilha>  $linhas
     */
    private function marcarRepetidas(array $linhas): void
    {
        $vencimentos = array_filter(array_map(fn (LinhaDaPlanilha $linha): ?string => $linha->vencimento?->toDateString(), $linhas));

        $existentes = $vencimentos === [] ? [] : Despesa::query()
            ->whereDate('vencimento', '>=', min($vencimentos))
            ->whereDate('vencimento', '<=', max($vencimentos))
            ->where('situacao', '!=', SituacaoDespesa::Cancelada)
            ->get(['descricao', 'valor_centavos', 'vencimento'])
            ->mapWithKeys(fn (Despesa $despesa): array => [
                LinhaDaPlanilha::montarChave($despesa->descricao, $despesa->valor_centavos, $despesa->vencimento->toDateString()) => true,
            ])
            ->all();

        $vistas = [];

        foreach ($linhas as $linha) {
            $chave = $linha->chave();

            if ($chave === null || $linha->erros !== []) {
                continue;
            }

            if (isset($existentes[$chave])) {
                $linha->duplicada = true;

                continue;
            }

            if (isset($vistas[$chave])) {
                $linha->avisos[] = "Igual à linha {$vistas[$chave]}. As duas entram.";
            } else {
                $vistas[$chave] = $linha->numero;
            }
        }
    }

    private function vincularCadastros(LinhaDaPlanilha $linha, Cadastros $cadastros): void
    {
        $cadastros->fornecedor($linha->fornecedor, $linha->documento);

        if ($linha->categoria !== null) {
            $cadastros->categoria($linha->categoria);
        }

        if ($linha->centroCusto !== null) {
            $cadastros->centroDeCusto($linha->centroCusto);
        }

        if ($linha->conta !== null) {
            $cadastros->conta($linha->conta);
        }
    }

    private function gravar(LinhaDaPlanilha $linha, PlanilhaImportada $registro, Cadastros $cadastros, ?int $categoriaPadrao): void
    {
        $despesa = new Despesa([
            'planilha_importada_id' => $registro->id,
            'descricao' => $linha->descricao,
            'fornecedor_id' => $cadastros->fornecedor($linha->fornecedor, $linha->documento),
            'categoria_id' => $linha->categoria !== null ? $cadastros->categoria($linha->categoria) : $categoriaPadrao,
            'centro_custo_id' => $linha->centroCusto !== null ? $cadastros->centroDeCusto($linha->centroCusto) : null,
            'valor_centavos' => $linha->valorCentavos,
            'vencimento' => $linha->vencimento->toDateString(),
            'competencia' => $linha->competencia?->toDateString(),
            'numero_documento' => $linha->numeroDocumento,
            'observacoes' => $linha->observacoes,
        ]);

        if (! $linha->paga()) {
            $despesa->save();

            return;
        }

        $despesa->salvarComoHistorica();
        $despesa->registrarPagamento([
            'pago_em' => $linha->pagoEm->toDateString(),
            'valor_centavos' => $linha->valorPagoCentavos ?? $linha->valorCentavos,
            'conta_pagamento_id' => $linha->conta !== null ? $cadastros->conta($linha->conta) : null,
            'observacoes' => 'Pagamento importado da planilha.',
        ]);
    }
}
