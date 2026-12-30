<?php

namespace App\Aprovacao;

use App\Models\Configuracao;

/**
 * Lembretes de aprovação, configurados em Administração › Perfis. Tudo
 * desligado por padrão.
 *
 * - Lembrete: quem aprova recebe, no máximo uma vez por dia, a lista do que
 *   espera por ela há mais de N horas.
 * - Aviso aos administradores: despesa parada há mais de N horas vai uma vez
 *   para quem administra o sistema.
 * - Aprovar pelo e-mail: o lembrete leva um link assinado para aprovar ou
 *   recusar sem entrar no sistema, só até um valor, só para despesa sem
 *   alerta "Conferir" (App\Aprovacao\LinkDeAprovacao).
 */
final readonly class Lembretes
{
    public const CHAVE = 'lembretes_aprovacao';

    /** Opções de "depois de quantas horas" (0 = desligado). */
    public const HORAS = [0, 4, 8, 24, 48, 72];

    /** Opções do aviso aos administradores (0 = desligado). */
    public const HORAS_ESCALAR = [0, 24, 48, 72, 120];

    /** Quanto tempo o link do e-mail vale. */
    public const HORAS_DO_LINK = 72;

    /** Quantas despesas cada e-mail lista; o resto fica na tela. */
    public const LIMITE = 30;

    public function __construct(
        public int $lembrarDepoisDeHoras = 0,
        public int $avisarAdministradoresDepoisDeHoras = 0,
        public bool $aprovarPeloEmail = false,
        public int $tetoDoEmailCentavos = 0,
    ) {}

    public static function atuais(): self
    {
        $valor = Configuracao::ler(self::CHAVE);
        $horas = (int) ($valor['lembrar_depois_de_horas'] ?? 0);
        $escalar = (int) ($valor['avisar_administradores_depois_de_horas'] ?? 0);

        return new self(
            lembrarDepoisDeHoras: in_array($horas, self::HORAS, true) ? $horas : 0,
            avisarAdministradoresDepoisDeHoras: in_array($escalar, self::HORAS_ESCALAR, true) ? $escalar : 0,
            aprovarPeloEmail: (bool) ($valor['aprovar_pelo_email'] ?? false),
            tetoDoEmailCentavos: max(0, (int) ($valor['teto_do_email_centavos'] ?? 0)),
        );
    }

    public function lembreteLigado(): bool
    {
        return $this->lembrarDepoisDeHoras > 0;
    }

    public function avisoAosAdministradoresLigado(): bool
    {
        return $this->avisarAdministradoresDepoisDeHoras > 0;
    }

    /** O link de aprovar vai no lembrete? */
    public function linkLigado(): bool
    {
        return $this->lembreteLigado() && $this->aprovarPeloEmail && $this->tetoDoEmailCentavos > 0;
    }

    public function salvar(): void
    {
        Configuracao::gravar(self::CHAVE, [
            'lembrar_depois_de_horas' => $this->lembrarDepoisDeHoras,
            'avisar_administradores_depois_de_horas' => $this->avisarAdministradoresDepoisDeHoras,
            'aprovar_pelo_email' => $this->aprovarPeloEmail,
            'teto_do_email_centavos' => $this->tetoDoEmailCentavos,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function paraTela(): array
    {
        return [
            'lembrarDepoisDeHoras' => $this->lembrarDepoisDeHoras,
            'avisarAdministradoresDepoisDeHoras' => $this->avisarAdministradoresDepoisDeHoras,
            'aprovarPeloEmail' => $this->aprovarPeloEmail,
            'tetoDoEmailCentavos' => $this->tetoDoEmailCentavos,
        ];
    }
}
