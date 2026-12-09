<?php

namespace App\Planilhas;

use Carbon\CarbonImmutable;

/**
 * Uma linha da planilha já interpretada: os dados da despesa, os erros que a
 * impedem de entrar e os avisos que não impedem.
 */
final class LinhaDaPlanilha
{
    public ?string $descricao = null;

    public ?string $fornecedor = null;

    public ?string $documento = null;

    public ?string $categoria = null;

    public ?string $centroCusto = null;

    public ?int $valorCentavos = null;

    public ?CarbonImmutable $vencimento = null;

    public ?CarbonImmutable $competencia = null;

    public ?string $numeroDocumento = null;

    public ?string $observacoes = null;

    public ?CarbonImmutable $pagoEm = null;

    public ?int $valorPagoCentavos = null;

    public ?string $conta = null;

    /** Já existe uma despesa igual (mesma descrição, valor e vencimento). */
    public bool $duplicada = false;

    /** @var list<string> */
    public array $erros = [];

    /** @var list<string> */
    public array $avisos = [];

    public function __construct(public readonly int $numero) {}

    public function entra(): bool
    {
        return $this->erros === [] && ! $this->duplicada;
    }

    public function paga(): bool
    {
        return $this->pagoEm !== null;
    }

    /**
     * Por que a linha fica de fora, para a tela e o registro da importação.
     */
    public function motivo(): ?string
    {
        if ($this->erros !== []) {
            return implode(' ', $this->erros);
        }

        return $this->duplicada ? 'Já existe uma despesa com a mesma descrição, valor e vencimento.' : null;
    }

    /**
     * Chave para achar despesa repetida: descrição, valor e vencimento.
     */
    public function chave(): ?string
    {
        if ($this->descricao === null || $this->vencimento === null) {
            return null;
        }

        return self::montarChave($this->descricao, $this->valorCentavos, $this->vencimento->toDateString());
    }

    public static function montarChave(string $descricao, ?int $valorCentavos, string $vencimento): string
    {
        return Campo::normalizar($descricao).'|'.($valorCentavos ?? '-').'|'.$vencimento;
    }
}
