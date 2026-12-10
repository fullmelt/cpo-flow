<?php

namespace App\Categorias;

use App\Models\Categoria;
use App\Planilhas\Campo;
use Illuminate\Support\Str;

/**
 * Todas as categorias em memória, para montar caminhos ("Setor › Software › Nuvem"),
 * achar a categoria de cima de tudo e as que ficam dentro de uma. A tabela é pequena:
 * carregue uma vez por tela ou cálculo, e não por linha.
 *
 * Não há limite de níveis. Um laço (A dentro de B dentro de A) não chega a ser gravado
 * (Categoria::podeFicarDentroDe()), mas os métodos daqui também não travam se houver um.
 */
final class Arvore
{
    /**
     * @param  array<int, string>  $nomes  id => nome
     * @param  array<int, ?int>  $pais  id => id da pai
     */
    private function __construct(
        private readonly array $nomes,
        private readonly array $pais,
    ) {}

    public static function carregar(): self
    {
        $categorias = Categoria::query()->get(['id', 'nome', 'categoria_pai_id']);

        return new self(
            $categorias->pluck('nome', 'id')->all(),
            $categorias->pluck('categoria_pai_id', 'id')->all(),
        );
    }

    public function existe(int $id): bool
    {
        return isset($this->nomes[$id]);
    }

    public function nome(int $id): string
    {
        return $this->nomes[$id] ?? '';
    }

    public function pai(int $id): ?int
    {
        return $this->pais[$id] ?? null;
    }

    /**
     * Ids do topo até a própria categoria.
     *
     * @return list<int>
     */
    public function linhagem(int $id): array
    {
        $ids = [];

        for ($atual = $id; $atual !== null && isset($this->nomes[$atual]) && ! in_array($atual, $ids, true); $atual = $this->pais[$atual] ?? null) {
            array_unshift($ids, $atual);
        }

        return $ids;
    }

    /**
     * "Setor de Tecnologia › Software › Nuvem".
     */
    public function nomeCompleto(int $id): string
    {
        return implode(' › ', array_map(fn (int $categoria): string => $this->nomes[$categoria], $this->linhagem($id)));
    }

    /**
     * A categoria de cima de tudo (a própria, se não estiver dentro de nenhuma).
     */
    public function raiz(int $id): int
    {
        return $this->linhagem($id)[0] ?? $id;
    }

    /**
     * O caminho sem a categoria de cima: "Software › Nuvem". Nulo para a própria raiz.
     */
    public function abaixoDaRaiz(int $id): ?string
    {
        $linhagem = array_slice($this->linhagem($id), 1);

        return $linhagem === [] ? null : implode(' › ', array_map(fn (int $categoria): string => $this->nomes[$categoria], $linhagem));
    }

    /**
     * A própria categoria e todas as que estão dentro dela, em qualquer nível.
     *
     * @return list<int>
     */
    public function comDescendentes(int $id): array
    {
        $ids = [$id];

        for ($i = 0; $i < count($ids); $i++) {
            foreach ($this->pais as $filha => $pai) {
                if ($pai === $ids[$i] && ! in_array($filha, $ids, true)) {
                    $ids[] = $filha;
                }
            }
        }

        return $ids;
    }

    /**
     * Ids cujo caminho inteiro contém o texto, sem diferenciar maiúsculas e acentos:
     * buscar "software" acha "Software" e tudo o que está dentro dela.
     *
     * @return list<int>
     */
    public function buscar(string $texto): array
    {
        $procurado = Campo::normalizar($texto);

        return array_values(array_filter(
            array_keys($this->nomes),
            fn (int $id): bool => str_contains(Campo::normalizar($this->nomeCompleto($id)), $procurado),
        ));
    }

    /**
     * Ids em ordem de árvore: cada categoria logo abaixo da de cima, em ordem alfabética.
     *
     * @param  ?list<int>  $somente  Limita a estas (as de cima entram só para ordenar).
     * @return list<int>
     */
    public function emOrdem(?array $somente = null): array
    {
        $chaves = [];

        foreach (array_keys($this->nomes) as $id) {
            if ($somente === null || in_array($id, $somente, true)) {
                $chaves[$id] = implode("\u{0}", array_map(
                    fn (int $categoria): string => Str::lower(Str::ascii($this->nomes[$categoria])),
                    $this->linhagem($id),
                ));
            }
        }

        asort($chaves, SORT_STRING);

        return array_keys($chaves);
    }
}
