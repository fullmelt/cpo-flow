<?php

namespace App\Notifications;

use App\Avisos\AvisoDeVencimento;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail do aviso de vencimento: contas atrasadas e a vencer, com link para cada uma.
 */
class AvisoDeVencimentos extends Notification
{
    public function __construct(public readonly AvisoDeVencimento $aviso) {}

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
            ->subject($this->aviso->assunto())
            ->markdown('emails.aviso-de-vencimentos', [
                'aviso' => $this->aviso,
                'nome' => $notifiable->name,
                'conta' => route('conta'),
                'atrasadas' => route('despesas', ['aba' => 'atrasadas']),
                'emAberto' => route('despesas', ['aba' => 'em_aberto']),
            ]);
    }
}
