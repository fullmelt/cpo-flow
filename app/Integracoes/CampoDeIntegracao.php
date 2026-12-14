<?php

namespace App\Integracoes;

use Closure;
use Illuminate\Validation\Rule;

/**
 * Um campo da tela de integrações (credencial ou configuração), descrito sem
 * depender de tela: a tela nova monta o formulário com paraTela() e o servidor
 * valida com regras().
 *
 * Credencial nunca volta para a tela: paraTela() só diz se ela já foi informada.
 */
final readonly class CampoDeIntegracao
{
    public const TEXTO = 'texto';

    public const SENHA = 'senha';

    public const TEXTO_LONGO = 'texto_longo';

    public const ESCOLHA = 'escolha';

    /** Valor em centavos, na moeda que o rótulo disser (a tela não põe "R$"). */
    public const DINHEIRO = 'dinheiro';

    /** Número de 0 a 100, com até duas casas, guardado como texto ("3.5"). */
    public const PERCENTUAL = 'percentual';

    /**
     * @param  array<string, string>  $opcoes  valor => rótulo (só em ESCOLHA)
     * @param  list<string|Closure>  $regras  regras extras do Laravel
     */
    public function __construct(
        public string $nome,
        public string $rotulo,
        public string $tipo = self::TEXTO,
        public ?string $ajuda = null,
        public array $opcoes = [],
        public bool $obrigatorio = false,
        public ?string $exemplo = null,
        public array $regras = [],
    ) {}

    /**
     * Regras de validação do valor. Credencial em branco mantém a salva, por isso
     * nunca é obrigatória aqui.
     *
     * @return list<mixed>
     */
    public function regras(bool $credencial): array
    {
        $regras = [$this->obrigatorio && ! $credencial ? 'required' : 'nullable'];

        $regras = [...$regras, ...match ($this->tipo) {
            self::ESCOLHA => ['string', Rule::in(array_keys($this->opcoes))],
            self::DINHEIRO => ['integer', 'min:0', 'max:999999999999'],
            self::PERCENTUAL => ['numeric', 'min:0', 'max:100', 'decimal:0,2'],
            self::TEXTO_LONGO => ['string', 'max:20000'],
            default => ['string', 'max:1000'],
        }];

        return [...$regras, ...$this->regras];
    }

    /**
     * Valor como vai para o banco (configuração): dinheiro em centavos inteiros,
     * percentual como texto com ponto.
     */
    public function normalizar(mixed $valor): mixed
    {
        if ($valor === null || $valor === '') {
            return match ($this->tipo) {
                self::DINHEIRO => 0,
                self::PERCENTUAL => '0',
                default => null,
            };
        }

        return match ($this->tipo) {
            self::DINHEIRO => (int) $valor,
            self::PERCENTUAL => (string) (0 + $valor),
            default => is_string($valor) ? trim($valor) : $valor,
        };
    }

    /**
     * @return array{nome: string, rotulo: string, tipo: string, ajuda: ?string, opcoes: list<array{id: string, nome: string}>, obrigatorio: bool, exemplo: ?string}
     */
    public function paraTela(): array
    {
        return [
            'nome' => $this->nome,
            'rotulo' => $this->rotulo,
            'tipo' => $this->tipo,
            'ajuda' => $this->ajuda,
            'opcoes' => array_map(
                fn (string $id, string $nome): array => ['id' => $id, 'nome' => $nome],
                array_keys($this->opcoes),
                array_values($this->opcoes),
            ),
            'obrigatorio' => $this->obrigatorio,
            'exemplo' => $this->exemplo,
        ];
    }
}
