<?php

namespace App\Faturas;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * O que foi lido de um documento. Campo nulo quer dizer "não está no documento
 * ou não deu para ter certeza"; nunca é preenchido com palpite.
 */
final readonly class LeituraDeFatura
{
    public function __construct(
        public bool $ehCobranca,
        public ?string $fornecedorNome = null,
        public ?string $fornecedorDocumento = null,
        public ?int $valorCentavos = null,
        public ?CarbonImmutable $vencimento = null,
        public ?CarbonImmutable $competencia = null,
        public ?string $numeroDocumento = null,
        public ?string $linhaDigitavel = null,
        public ?string $observacao = null,
    ) {}

    /**
     * Monta a leitura a partir da resposta do modelo, descartando o que vier fora do formato pedido.
     *
     * @param  array<string, mixed>  $dados
     */
    public static function deResposta(array $dados): self
    {
        $texto = fn (string $campo, int $limite): ?string => filled($dados[$campo] ?? null)
            ? mb_substr(trim((string) $dados[$campo]), 0, $limite)
            : null;

        $digitos = fn (string $campo): ?string => filled($dados[$campo] ?? null)
            ? (preg_replace('/\D/', '', (string) $dados[$campo]) ?: null)
            : null;

        $documento = $digitos('fornecedor_documento');
        // Boleto tem 47 dígitos, conta de consumo 48 e código de barras 44. Fora disso não é linha digitável.
        $linha = $digitos('linha_digitavel');

        return new self(
            ehCobranca: ($dados['eh_cobranca'] ?? false) === true,
            fornecedorNome: $texto('fornecedor_nome', 255),
            fornecedorDocumento: in_array(strlen((string) $documento), [11, 14], true) ? $documento : null,
            valorCentavos: self::centavos($dados['valor_total'] ?? null),
            vencimento: self::data($dados['vencimento'] ?? null, 'Y-m-d'),
            competencia: self::data($dados['competencia'] ?? null, 'Y-m')?->startOfMonth(),
            numeroDocumento: $texto('numero_documento', 60),
            linhaDigitavel: in_array(strlen((string) $linha), [44, 47, 48], true) ? $linha : null,
            observacao: $texto('observacao', 500),
        );
    }

    /**
     * "1234.56" vira 123456. Qualquer outro formato é recusado.
     */
    private static function centavos(mixed $valor): ?int
    {
        if (! is_string($valor) || ! preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', trim($valor), $partes)) {
            return null;
        }

        return (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
    }

    private static function data(mixed $valor, string $formato): ?CarbonImmutable
    {
        if (! is_string($valor)) {
            return null;
        }

        try {
            $data = CarbonImmutable::createFromFormat('!'.$formato, trim($valor));
        } catch (Throwable) {
            return null;
        }

        return $data && $data->format($formato) === trim($valor) ? $data : null;
    }
}
