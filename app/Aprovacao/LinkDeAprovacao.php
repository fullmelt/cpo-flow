<?php

namespace App\Aprovacao;

use App\Enums\SituacaoAprovacao;
use App\Models\Despesa;
use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * O link do lembrete que aprova ou recusa uma despesa sem entrar no sistema.
 *
 * É assinado (URL::temporarySignedRoute), vale Lembretes::HORAS_DO_LINK horas e
 * é de uma pessoa e de uma versão da despesa: se valor, fornecedor ou
 * vencimento mudarem, ou se a despesa sair da fila e voltar, o link deixa de
 * valer. Abrir o link só mostra a despesa (GET); decidir é um POST, para um
 * leitor de e-mail que abre os links sozinho não aprovar nada. Na hora de
 * decidir tudo é conferido de novo: regra ligada, teto, alertas, pessoa ativa
 * e com a permissão, e que não foi ela quem lançou.
 */
final class LinkDeAprovacao
{
    /**
     * O link, ou null quando esta despesa não pode ser decidida por e-mail.
     *
     * @param  list<Alerta>|null  $alertas  já calculados (null calcula aqui)
     */
    public static function para(Despesa $despesa, User $usuario, Lembretes $lembretes, ?array $alertas = null): ?string
    {
        if (self::problema($despesa, $usuario, $lembretes, $alertas) !== null) {
            return null;
        }

        return URL::temporarySignedRoute(
            'aprovacao-por-email',
            now()->addHours(Lembretes::HORAS_DO_LINK),
            ['despesa' => $despesa->id, 'usuario' => $usuario->id, 'versao' => self::versao($despesa)],
        );
    }

    /**
     * Por que a despesa não pode ser decidida pelo link agora (null: pode).
     *
     * @param  list<Alerta>|null  $alertas
     */
    public static function problema(Despesa $despesa, User $usuario, Lembretes $lembretes, ?array $alertas = null, ?string $versao = null): ?string
    {
        return match (true) {
            ! $lembretes->linkLigado() => 'A aprovação pelo e-mail foi desligada.',
            $despesa->aprovacao !== SituacaoAprovacao::Pendente || $despesa->situacao->encerrada() => 'Esta despesa não está mais aguardando aprovação.',
            $versao !== null && ! hash_equals(self::versao($despesa), $versao) => 'A despesa mudou depois que o e-mail foi enviado.',
            ! $usuario->ativo => 'Seu acesso ao CPO Flow está desativado.',
            ! $usuario->can('aprovar', $despesa) => $despesa->criado_por === $usuario->id
                ? 'Quem lançou a despesa não pode aprová-la nem recusá-la.'
                : 'Seu perfil não aprova despesas.',
            $despesa->valor_centavos === null || $despesa->valor_centavos > $lembretes->tetoDoEmailCentavos => 'O valor passa do limite para decidir pelo e-mail.',
            Alertas::risco($alertas ?? Alertas::da($despesa)) === Alerta::ALTO => 'A despesa tem um alerta para conferir.',
            default => null,
        };
    }

    /**
     * Um resumo do que importa na despesa: se mudar, o link deixa de valer.
     */
    public static function versao(Despesa $despesa): string
    {
        return substr(hash_hmac('sha256', implode('|', [
            $despesa->id,
            $despesa->valor_centavos,
            $despesa->fornecedor_id,
            $despesa->vencimento?->toDateString(),
            $despesa->aprovacao?->value,
            $despesa->aprovacao_pedida_em?->getTimestamp(),
        ]), (string) config('app.key')), 0, 24);
    }
}
