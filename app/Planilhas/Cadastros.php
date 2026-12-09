<?php

namespace App\Planilhas;

use App\Enums\TipoContaPagamento;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Fornecedor;
use App\Support\Documento;
use Closure;
use InvalidArgumentException;

/**
 * Acha, pelo nome escrito na planilha, o fornecedor, a categoria, o centro de
 * custo e a conta de pagamento já cadastrados, sem diferenciar maiúsculas e
 * acentos. O que não existe entra na lista de novos: na prévia só é contado;
 * na importação ($criar = true) é cadastrado, uma vez só por nome.
 */
final class Cadastros
{
    public const FORNECEDORES = 'fornecedores';

    public const CATEGORIAS = 'categorias';

    public const CENTROS_CUSTO = 'centros_custo';

    public const CONTAS = 'contas';

    /** Separadores aceitos entre categoria pai e filha. */
    private const SEPARADORES = ['›', '>'];

    /** @var array<string, int> dígitos do CNPJ/CPF => id */
    private array $fornecedoresPorDocumento = [];

    /** @var array<string, int> nome normalizado => id */
    private array $fornecedoresPorNome = [];

    /** @var list<array{id: int, chave: string, pai: ?int}> */
    private array $categorias = [];

    /** @var array<string, int> código, nome ou "código nome", normalizados => id */
    private array $centros = [];

    /** @var array<string, int> */
    private array $contas = [];

    /** @var array<string, array<string, string>> tipo => chave => nome para a tela */
    private array $novos = [self::FORNECEDORES => [], self::CATEGORIAS => [], self::CENTROS_CUSTO => [], self::CONTAS => []];

    /** @var array<string, array<string, int>> tipo => chave => id criado */
    private array $criados = [self::FORNECEDORES => [], self::CATEGORIAS => [], self::CENTROS_CUSTO => [], self::CONTAS => []];

    public function __construct(private readonly bool $criar = false)
    {
        foreach (Fornecedor::query()->orderBy('id')->get(['id', 'nome', 'documento']) as $fornecedor) {
            $digitos = preg_replace('/\D/', '', (string) $fornecedor->documento);

            if ($digitos !== '') {
                $this->fornecedoresPorDocumento[$digitos] ??= $fornecedor->id;
            }

            $this->fornecedoresPorNome[Campo::normalizar($fornecedor->nome)] ??= $fornecedor->id;
        }

        foreach (Categoria::query()->orderBy('id')->get(['id', 'nome', 'categoria_pai_id']) as $categoria) {
            $this->categorias[] = ['id' => $categoria->id, 'chave' => Campo::normalizar($categoria->nome), 'pai' => $categoria->categoria_pai_id];
        }

        foreach (CentroCusto::query()->orderBy('id')->get(['id', 'codigo', 'nome']) as $centro) {
            foreach (array_filter([$centro->codigo, $centro->nome, $centro->codigo ? $centro->codigo.' '.$centro->nome : null]) as $texto) {
                $this->centros[Campo::normalizar($texto)] ??= $centro->id;
            }
        }

        foreach (ContaPagamento::query()->orderBy('id')->get(['id', 'nome']) as $conta) {
            $this->contas[Campo::normalizar($conta->nome)] ??= $conta->id;
        }
    }

    /**
     * Pelo CNPJ/CPF, se vier e for válido; senão, pelo nome.
     */
    public function fornecedor(?string $nome, ?string $documento): ?int
    {
        $digitos = Documento::valido($documento) ? preg_replace('/\D/', '', (string) $documento) : null;

        if ($digitos !== null && isset($this->fornecedoresPorDocumento[$digitos])) {
            return $this->fornecedoresPorDocumento[$digitos];
        }

        if ($nome === null) {
            return null;
        }

        $chave = Campo::normalizar($nome);

        if (isset($this->fornecedoresPorNome[$chave])) {
            return $this->fornecedoresPorNome[$chave];
        }

        return $this->novo(self::FORNECEDORES, $chave, $nome, function () use ($nome, $digitos, $chave): int {
            $id = Fornecedor::create([
                'nome' => mb_substr($nome, 0, 255),
                'documento' => $digitos !== null ? Documento::formatar($digitos) : null,
                'observacoes' => 'Cadastrado pela importação de planilha.',
            ])->id;

            $this->fornecedoresPorNome[$chave] = $id;

            if ($digitos !== null) {
                $this->fornecedoresPorDocumento[$digitos] = $id;
            }

            return $id;
        });
    }

    /**
     * Confere o texto da categoria sem cadastrar nada.
     *
     * @throws InvalidArgumentException com a mensagem para a pessoa
     */
    public function conferirCategoria(string $texto): void
    {
        $partes = $this->partesDaCategoria($texto);

        if (count($partes) === 1 && count($this->categoriasComNome(Campo::normalizar($partes[0]))) > 1) {
            throw new InvalidArgumentException("há mais de uma categoria \"{$partes[0]}\". Escreva com a categoria pai, como \"Pai › {$partes[0]}\".");
        }
    }

    /**
     * "Telefonia" acha a categoria pelo nome (em qualquer nível); "Serviços › Telefonia"
     * acha a filha dentro da pai, e assim por diante em quantos níveis vierem. O primeiro
     * nome é procurado em qualquer nível (de preferência entre as de cima), para
     * "Software › Nuvem" continuar valendo depois que Software foi posta dentro de outra.
     * O que falta no caminho é cadastrado. Chame conferirCategoria() antes.
     */
    public function categoria(string $texto): ?int
    {
        $partes = $this->partesDaCategoria($texto);

        if (count($partes) === 1) {
            $chave = Campo::normalizar($partes[0]);
            $iguais = $this->categoriasComNome($chave);

            return $iguais !== [] ? $iguais[0]['id'] : $this->novaCategoria($partes[0], null, null);
        }

        $iguais = $this->categoriasComNome(Campo::normalizar($partes[0]));
        $primeira = collect($iguais)->firstWhere('pai', null) ?? $iguais[0] ?? null;
        $idAtual = $primeira['id'] ?? $this->novaCategoria($partes[0], null, null);
        $caminho = $partes[0];

        foreach (array_slice($partes, 1) as $nome) {
            $chave = Campo::normalizar($nome);
            $filha = $idAtual === null ? null : collect($this->categorias)
                ->first(fn (array $categoria): bool => $categoria['pai'] === $idAtual && $categoria['chave'] === $chave);

            $idAtual = $filha['id'] ?? $this->novaCategoria($nome, $caminho, $idAtual);
            $caminho .= ' › '.$nome;
        }

        return $idAtual;
    }

    public function centroDeCusto(string $texto): ?int
    {
        $chave = Campo::normalizar($texto);

        return $this->centros[$chave] ?? $this->novo(self::CENTROS_CUSTO, $chave, $texto, function () use ($texto, $chave): int {
            return $this->centros[$chave] = CentroCusto::create(['nome' => mb_substr($texto, 0, 255)])->id;
        });
    }

    public function conta(string $texto): ?int
    {
        $chave = Campo::normalizar($texto);

        return $this->contas[$chave] ?? $this->novo(self::CONTAS, $chave, $texto, function () use ($texto, $chave): int {
            return $this->contas[$chave] = ContaPagamento::create([
                'nome' => mb_substr($texto, 0, 255),
                'tipo' => TipoContaPagamento::Outro,
                'observacoes' => 'Cadastrada pela importação de planilha.',
            ])->id;
        });
    }

    /**
     * O que não existia, com o nome para a tela.
     *
     * @return array<string, list<string>>
     */
    public function novos(): array
    {
        return array_map(fn (array $nomes): array => array_values($nomes), $this->novos);
    }

    /**
     * Quantos de cada tipo, só os que têm algum.
     *
     * @return array<string, int>
     */
    public function contagemDosNovos(): array
    {
        return array_filter(array_map('count', $this->novos));
    }

    /**
     * @return list<string>
     */
    private function partesDaCategoria(string $texto): array
    {
        $partes = array_values(array_filter(
            array_map('trim', explode('›', str_replace(self::SEPARADORES, '›', $texto))),
            fn (string $parte): bool => $parte !== '',
        ));

        return $partes;
    }

    /**
     * @return list<array{id: int, chave: string, pai: ?int}>
     */
    private function categoriasComNome(string $chave): array
    {
        return array_values(array_filter($this->categorias, fn (array $categoria): bool => $categoria['chave'] === $chave));
    }

    /**
     * @param  ?string  $caminhoPai  "Setor › Software", para a tela e para não cadastrar duas vezes.
     */
    private function novaCategoria(string $nome, ?string $caminhoPai, ?int $idPai): ?int
    {
        $chave = Campo::normalizar(($caminhoPai !== null ? $caminhoPai.' › ' : '').$nome);
        $rotulo = $caminhoPai !== null ? $caminhoPai.' › '.$nome : $nome;

        return $this->novo(self::CATEGORIAS, $chave, $rotulo, function () use ($nome, $idPai): int {
            $categoria = Categoria::create(['nome' => mb_substr($nome, 0, 255), 'categoria_pai_id' => $idPai]);
            $this->categorias[] = ['id' => $categoria->id, 'chave' => Campo::normalizar($nome), 'pai' => $idPai];

            return $categoria->id;
        });
    }

    /**
     * @param  Closure(): int  $cadastrar
     */
    private function novo(string $tipo, string $chave, string $nome, Closure $cadastrar): ?int
    {
        $this->novos[$tipo][$chave] ??= $nome;

        if (! $this->criar) {
            return null;
        }

        return $this->criados[$tipo][$chave] ??= $cadastrar();
    }
}
