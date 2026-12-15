<?php

namespace App\Avisos;

use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\User;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * O que vai no aviso de vencimento de uma pessoa: as contas atrasadas e as que
 * vencem de hoje até daqui a N dias (o que ela escolheu em Minha conta).
 * Só despesas em aberto; pagas e canceladas nunca entram.
 */
final class AvisoDeVencimento
{
    /** Opções da tela: dias de antecedência. */
    public const DIAS = [1, 3, 5, 7, 15];

    /** Quantas linhas cada lista mostra no e-mail; o resto vira "e mais N". */
    public const LIMITE = 30;

    /**
     * @param  Collection<int, array<string, mixed>>  $atrasadas
     * @param  Collection<int, array<string, mixed>>  $aVencer
     */
    private function __construct(
        public readonly Carbon $hoje,
        public readonly int $dias,
        public readonly Collection $atrasadas,
        public readonly int $totalAtrasadas,
        public readonly int $centavosAtrasadas,
        public readonly Collection $aVencer,
        public readonly int $totalAVencer,
        public readonly int $centavosAVencer,
    ) {}

    public static function montar(int $dias, ?Carbon $hoje = null): self
    {
        $hoje = ($hoje ?? today())->copy()->startOfDay();

        // As mesmas regras do escopo atrasadas() (aba Atrasadas da lista), mas a partir do dia de referência.
        $atrasadas = Despesa::query()
            ->where('situacao', SituacaoDespesa::APagar)
            ->whereDate('vencimento', '<', $hoje);
        $aVencer = Despesa::query()
            ->emAberto()
            ->whereDate('vencimento', '>=', $hoje)
            ->whereDate('vencimento', '<=', $hoje->copy()->addDays($dias));

        return new self(
            $hoje,
            $dias,
            self::linhas(clone $atrasadas, $hoje),
            (clone $atrasadas)->count(),
            (int) (clone $atrasadas)->sum('valor_centavos'),
            self::linhas(clone $aVencer, $hoje),
            (clone $aVencer)->count(),
            (int) (clone $aVencer)->sum('valor_centavos'),
        );
    }

    /** Pessoas que pediram o aviso e ainda podem ver despesas. */
    public static function podeReceber(User $usuario): bool
    {
        return $usuario->ativo
            && $usuario->aviso_vencimento_dias !== null
            && $usuario->can('viewAny', Despesa::class);
    }

    public function vazio(): bool
    {
        return $this->totalAtrasadas === 0 && $this->totalAVencer === 0;
    }

    public function assunto(): string
    {
        $partes = [];

        if ($this->totalAtrasadas > 0) {
            $partes[] = $this->totalAtrasadas === 1 ? '1 conta atrasada' : "{$this->totalAtrasadas} contas atrasadas";
        }

        if ($this->totalAVencer > 0) {
            $partes[] = $this->totalAVencer === 1 ? '1 a vencer' : "{$this->totalAVencer} a vencer";
        }

        return 'CPO Flow: '.implode(' e ', $partes);
    }

    /**
     * Texto vindo do cadastro dentro do Markdown do e-mail: sem virar link, negrito ou coluna nova
     * (o HTML o Blade já escapa).
     */
    public static function texto(?string $texto): string
    {
        return addcslashes(str_replace(["\r", "\n"], ' ', (string) $texto), '\\`*_[]|');
    }

    /**
     * @param  Builder<Despesa>  $consulta
     * @return Collection<int, array<string, mixed>>
     */
    private static function linhas($consulta, Carbon $hoje): Collection
    {
        return $consulta
            ->with('fornecedor:id,nome')
            ->orderBy('vencimento')
            ->orderBy('id')
            ->limit(self::LIMITE)
            ->get()
            ->map(function (Despesa $despesa) use ($hoje): array {
                $dias = (int) $hoje->diffInDays($despesa->vencimento->copy()->startOfDay(), false);

                return [
                    'descricao' => $despesa->descricao,
                    'fornecedor' => $despesa->fornecedor?->nome,
                    'vencimento' => $despesa->vencimento->format('d/m/Y'),
                    'quando' => match (true) {
                        $dias < -1 => 'há '.abs($dias).' dias',
                        $dias === -1 => 'ontem',
                        $dias === 0 => 'hoje',
                        $dias === 1 => 'amanhã',
                        default => "em {$dias} dias",
                    },
                    'valor' => $despesa->valor_centavos === null ? 'aguardando valor'
                        // Espaço que não quebra: na coluna estreita do e-mail, o "R$" fica junto do número.
                        : str_replace(' ', "\u{00A0}", Dinheiro::formatar($despesa->valor_centavos)),
                    'observacao' => match (true) {
                        $despesa->situacao === SituacaoDespesa::AguardandoValor => 'falta o valor',
                        $despesa->aprovacao === SituacaoAprovacao::Pendente => 'aguardando aprovação',
                        $despesa->aprovacao === SituacaoAprovacao::Recusada => 'recusada na aprovação',
                        default => null,
                    },
                    'link' => route('despesas.detalhe', $despesa->id),
                ];
            });
    }
}
