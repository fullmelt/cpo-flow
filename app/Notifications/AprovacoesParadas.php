<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso aos administradores: despesas paradas na aprovação há mais de N horas.
 * Cada despesa vem uma vez só.
 */
class AprovacoesParadas extends Notification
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
            ->subject($this->total === 1 ? 'CPO Flow: 1 despesa parada na aprovação' : "CPO Flow: {$this->total} despesas paradas na aprovação")
            ->markdown('emails.aprovacoes-paradas', [
                'nome' => $notifiable->name,
                'linhas' => $this->linhas,
                'total' => $this->total,
                'centavos' => $this->centavos,
                'horas' => $this->horas,
                'fila' => route('aprovacoes'),
                'perfis' => route('perfis'),
            ]);
    }
}
