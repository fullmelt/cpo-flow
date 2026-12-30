<?php

namespace App\Aprovacao;

use App\Models\Despesa;
use App\Support\Dinheiro;
use Carbon\CarbonInterface;

/**
 * Uma despesa como os e-mails de aprovação a mostram.
 */
final class LinhaDoLembrete
{
    /**
     * @param  list<Alerta>  $alertas
     * @return array{descricao: string, fornecedor: ?string, valor: string, vencimento: string, espera: string, alerta: ?string, detalhe: string, link: ?string}
     */
    public static function de(Despesa $despesa, array $alertas, CarbonInterface $agora, ?string $link = null): array
    {
        $risco = Alertas::risco($alertas);

        return [
            'descricao' => $despesa->descricao,
            'fornecedor' => $despesa->fornecedor?->nome,
            'valor' => $despesa->valor_centavos !== null ? str_replace(' ', "\u{00A0}", Dinheiro::formatar($despesa->valor_centavos)) : 'sem valor',
            'vencimento' => $despesa->vencimento->format('d/m/Y'),
            'espera' => self::espera(self::desde($despesa), $agora),
            'alerta' => match ($risco) {
                Alerta::ALTO => 'Conferir',
                Alerta::ATENCAO => 'Atenção',
                default => null,
            },
            'detalhe' => route('despesas.detalhe', $despesa->id),
            'link' => $link,
        ];
    }

    /** Desde quando a despesa espera aprovação. */
    public static function desde(Despesa $despesa): CarbonInterface
    {
        return $despesa->aprovacao_pedida_em ?? $despesa->updated_at;
    }

    private static function espera(CarbonInterface $desde, CarbonInterface $agora): string
    {
        $horas = (int) floor(max(0, $desde->diffInMinutes($agora)) / 60);

        return match (true) {
            $horas < 1 => 'menos de 1 hora',
            $horas < 24 => $horas === 1 ? '1 hora' : "{$horas} horas",
            default => ($dias = intdiv($horas, 24)) === 1 ? '1 dia' : "{$dias} dias",
        };
    }
}
