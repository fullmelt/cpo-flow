<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tarefas agendadas. No Railway, o serviço "agendador" roda `php artisan schedule:work`.
 * Horários no fuso de São Paulo.
 */

// Despesas das recorrências (mês corrente e o seguinte). Repetir não duplica.
Schedule::command('cpo:gerar-recorrencias')
    ->dailyAt('05:30')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();

// Valores das integrações (CloudTalk...) para meses já encerrados.
Schedule::command('cpo:importar-valores')
    ->dailyAt('06:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();

// Faturas em PDF deixadas na pasta do Google Drive: registra as novas e manda ler.
Schedule::command('cpo:buscar-faturas')
    ->hourlyAt(10)
    ->withoutOverlapping()
    ->onOneServer();

// Aviso de vencimento por e-mail, para quem pediu em Minha conta. Dias úteis, antes do expediente.
Schedule::command('cpo:avisar-vencimentos')
    ->weekdays()
    ->dailyAt('07:30')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();

// Lembretes de aprovação e aviso aos administradores (Perfis › Lembretes de aprovação). Dias úteis, no expediente;
// cada pessoa recebe no máximo um lembrete por dia e cada despesa parada vai uma vez aos administradores.
Schedule::command('cpo:lembrar-aprovacoes')
    ->weekdays()
    ->hourlyAt(20)
    ->between('8:00', '18:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();
