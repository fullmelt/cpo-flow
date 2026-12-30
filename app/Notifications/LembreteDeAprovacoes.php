<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lembrete para quem aprova: o que espera por ela há mais de N horas. Quando a
 * aprovação pelo e-mail está ligada, as despesas que podem ser decididas assim
 * levam o link (App\Aprovacao\LinkDeAprovacao).
 */
class LembreteDeAprovacoes extends Notification
{
    /**
     * @param  list<array<string, mixed>>  $linhas  LinhaDoLembrete::de()
     */
    public function __construct(
        public readonly array $linhas,
        public readonly int $total,
        public readonly int $centavos,
        public readonly int $horas,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->total === 1 ? 'CPO Flow: 1 despesa esperando sua aprovação' : "CPO Flow: {$this->total} despesas esperando sua aprovação")
            ->markdown('emails.lembrete-de-aprovacoes', [
                'nome' => $notifiable->name,
                'linhas' => $this->linhas,
                'total' => $this->total,
                'centavos' => $this->centavos,
                'horas' => $this->horas,
                'fila' => route('aprovacoes'),
                'comLink' => collect($this->linhas)->contains(fn (array $l): bool => $l['link'] !== null),
            ]);
    }
}
