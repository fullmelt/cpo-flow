<?php

namespace App\Categorias;

use App\Models\Categoria;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\Recorrencia;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Propõe a categoria de uma despesa nova pela descrição. Primeiro o que a
 * equipe já fez (mesma descrição, depois mesmo fornecedor), que é instantâneo
 * e não custa nada; só sem histórico pergunta ao Claude.
 */
final class SugestorDeCategoria
{
    /** Quantas despesas recentes entram no histórico. */
    private const HISTORICO = 1000;

    /** Quantos exemplos vão para o Claude. */
    private const EXEMPLOS = 40;

    /** Mês escrito por extenso ou abreviado não muda a natureza da despesa. */
    private const MESES = [
        'janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
        'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez',
    ];

    public function __construct(private ClassificadorDeCategorias $classificador) {}

    public function sugerir(?string $descricao, ?int $fornecedorId = null): ?SugestaoDeCategoria
    {
        $chave = self::normalizar((string) $descricao);
        $ativas = Categoria::opcoesParaSelecao();

        if ($chave === '' || $ativas === []) {
            return null;
        }

        $historico = $this->historico()->filter(fn (array $item): bool => isset($ativas[$item['categoria_id']]));

        $igual = $historico->firstWhere('chave', $chave);

        if ($igual !== null) {
            return new SugestaoDeCategoria($igual['categoria_id'], SugestaoDeCategoria::HISTORICO);
        }

        $doFornecedor = $fornecedorId ? $this->categoriaDoFornecedor($historico, $fornecedorId) : null;

        if ($doFornecedor !== null) {
            return new SugestaoDeCategoria($doFornecedor, SugestaoDeCategoria::FORNECEDOR);
        }

        $fornecedor = $fornecedorId ? Fornecedor::query()->whereKey($fornecedorId)->value('nome') : null;
        $exemplos = $historico->unique('chave')->take(self::EXEMPLOS)
            ->map(fn (array $item): array => ['descricao' => $item['descricao'], 'categoria' => $ativas[$item['categoria_id']]])
            ->values()->all();

        // A mesma pergunta, com as mesmas categorias, tem a mesma resposta: não paga duas vezes.
        $pergunta = 'sugestao-categoria:'.sha1(json_encode([$chave, $fornecedor, $ativas]));
        $id = Cache::get($pergunta) ?? $this->classificador->classificar(trim((string) $descricao), $fornecedor, $ativas, $exemplos);

        if ($id === null || ! isset($ativas[$id])) {
            return null;
        }

        Cache::put($pergunta, $id, now()->addDays(30));

        return new SugestaoDeCategoria($id, SugestaoDeCategoria::CLAUDE);
    }

    /**
     * "Linhas móveis (12/2026)" e "Linhas Moveis - dezembro" viram "linhas moveis".
     */
    public static function normalizar(string $descricao): string
    {
        $palavras = preg_split('/[^a-z0-9]+/', Str::ascii(mb_strtolower($descricao)), flags: PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_filter(
            $palavras,
            fn (string $palavra): bool => ! ctype_digit($palavra) && ! in_array($palavra, self::MESES, true),
        ));
    }

    /**
     * Despesas e recorrências já classificadas, das mais novas para as mais antigas.
     *
     * @return Collection<int, array{chave: string, descricao: string, categoria_id: int, fornecedor_id: ?int}>
     */
    private function historico(): Collection
    {
        $item = fn ($registro): array => [
            'chave' => self::normalizar($registro->descricao),
            'descricao' => trim(preg_replace('/\(\d{2}\/\d{4}\)/', '', $registro->descricao)),
            'categoria_id' => (int) $registro->categoria_id,
            'fornecedor_id' => $registro->fornecedor_id,
        ];

        $recorrencias = Recorrencia::query()->latest('id')->get(['descricao', 'categoria_id', 'fornecedor_id'])->map($item);
        $despesas = Despesa::query()->latest('id')->limit(self::HISTORICO)->get(['descricao', 'categoria_id', 'fornecedor_id'])->map($item);

        return $despesas->concat($recorrencias)->filter(fn (array $item): bool => $item['chave'] !== '')->values();
    }

    /**
     * A categoria de quase todas as despesas do fornecedor (pelo menos duas e dois terços).
     *
     * @param  Collection<int, array{categoria_id: int, fornecedor_id: ?int}>  $historico
     */
    private function categoriaDoFornecedor(Collection $historico, int $fornecedorId): ?int
    {
        $categorias = $historico->where('fornecedor_id', $fornecedorId)->take(20)->countBy('categoria_id');
        $total = $categorias->sum();

        if ($total === 0) {
            return null;
        }

        $vezes = $categorias->max();

        return $vezes >= 2 && $vezes * 3 >= $total * 2 ? (int) $categorias->search($vezes) : null;
    }
}
