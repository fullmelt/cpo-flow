<?php

namespace App\Console\Commands;

use App\Aprovacao\Alerta;
use App\Aprovacao\Alertas;
use App\Aprovacao\Lembretes;
use App\Aprovacao\LinhaDoLembrete;
use App\Aprovacao\LinkDeAprovacao;
use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\User;
use App\Notifications\AprovacoesParadas;
use App\Notifications\LembreteDeAprovacoes;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Lembra quem aprova do que espera há mais de N horas (no máximo um e-mail por
 * pessoa por dia) e avisa os administradores, uma vez por despesa, do que está
 * parado há mais tempo. Configurado em Perfis › Lembretes de aprovação.
 */
class LembrarAprovacoes extends Command
{
    protected $signature = 'cpo:lembrar-aprovacoes';

    protected $description = 'Lembra por e-mail as despesas que esperam aprovação e avisa os administradores das paradas';

    public function handle(): int
    {
        $lembretes = Lembretes::atuais();

        if (! RegrasDeAprovacao::atuais()->exigir || (! $lembretes->lembreteLigado() && ! $lembretes->avisoAosAdministradoresLigado())) {
            $this->info('Lembretes desligados.');

            return self::SUCCESS;
        }

        $agora = now();
        $pendentes = Despesa::query()
            ->with(['fornecedor', 'categoria', 'recorrencia'])
            ->where('aprovacao', SituacaoAprovacao::Pendente)
            ->whereNotIn('situacao', [SituacaoDespesa::Paga, SituacaoDespesa::Cancelada])
            ->orderBy('vencimento')
            ->orderBy('id')
            ->get();

        if ($pendentes->isEmpty()) {
            $this->info('Nada esperando aprovação.');

            return self::SUCCESS;
        }

        $alertas = Alertas::para($pendentes);
        $lembrados = $lembretes->lembreteLigado() ? $this->lembrar($pendentes, $alertas, $lembretes) : 0;
        $avisadas = $lembretes->avisoAosAdministradoresLigado() ? $this->avisarAdministradores($pendentes, $alertas, $lembretes) : 0;

        $this->info("Lembretes enviados: {$lembrados}. Despesas paradas avisadas: {$avisadas}.");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Despesa>  $pendentes
     * @param  array<int, list<Alerta>>  $alertas
     */
    private function lembrar(Collection $pendentes, array $alertas, Lembretes $lembretes): int
    {
        $agora = now();
        $limite = $agora->copy()->subHours($lembretes->lembrarDepoisDeHoras);
        $esperando = $pendentes->filter(fn (Despesa $d): bool => LinhaDoLembrete::desde($d) <= $limite)->values();

        if ($esperando->isEmpty()) {
            return 0;
        }

        $enviados = 0;

        User::query()
            ->where('ativo', true)
            ->where(fn ($q) => $q->whereNull('lembrete_aprovacao_enviado_em')->orWhereDate('lembrete_aprovacao_enviado_em', '<', $agora->toDateString()))
            ->orderBy('id')
            ->each(function (User $usuario) use ($esperando, $alertas, $lembretes, $agora, &$enviados): void {
                if (! $usuario->can('despesas.aprovar')) {
                    return;
                }

                $minhas = $esperando->filter(fn (Despesa $d): bool => $usuario->can('aprovar', $d))->values();

                if ($minhas->isEmpty()) {
                    return;
                }

                $linhas = $minhas->take(Lembretes::LIMITE)
                    ->map(fn (Despesa $d): array => LinhaDoLembrete::de(
                        $d,
                        $alertas[$d->id] ?? [],
                        $agora,
                        LinkDeAprovacao::para($d, $usuario, $lembretes, $alertas[$d->id] ?? []),
                    ))
                    ->all();

                try {
                    $usuario->notify(new LembreteDeAprovacoes($linhas, $minhas->count(), (int) $minhas->sum('valor_centavos'), $lembretes->lembrarDepoisDeHoras));
                } catch (Throwable $erro) {
                    // Sem marcar: a próxima rodada tenta de novo. O e-mail da pessoa não vai para o log.
                    report($erro);
                    $this->warn("Falha ao lembrar o usuário #{$usuario->id}.");

                    return;
                }

                $enviados++;
                // Controle interno, fora da trilha de ações.
                $usuario->forceFill(['lembrete_aprovacao_enviado_em' => $agora->toDateString()])->saveQuietly();
            });

        return $enviados;
    }

    /**
     * @param  Collection<int, Despesa>  $pendentes
     * @param  array<int, list<Alerta>>  $alertas
     */
    private function avisarAdministradores(Collection $pendentes, array $alertas, Lembretes $lembretes): int
    {
        $agora = now();
        $limite = $agora->copy()->subHours($lembretes->avisarAdministradoresDepoisDeHoras);
        $paradas = $pendentes
            ->filter(fn (Despesa $d): bool => $d->aprovacao_escalada_em === null && LinhaDoLembrete::desde($d) <= $limite)
            ->values();

        if ($paradas->isEmpty()) {
            return 0;
        }

        $administradores = User::query()->where('ativo', true)->orderBy('id')->get()
            ->filter(fn (User $u): bool => $u->can('usuarios.gerenciar'));

        $linhas = $paradas->take(Lembretes::LIMITE)
            ->map(fn (Despesa $d): array => LinhaDoLembrete::de($d, $alertas[$d->id] ?? [], $agora))
            ->all();
        $algum = false;

        foreach ($administradores as $administrador) {
            try {
                $administrador->notify(new AprovacoesParadas($linhas, $paradas->count(), (int) $paradas->sum('valor_centavos'), $lembretes->avisarAdministradoresDepoisDeHoras));
                $algum = true;
            } catch (Throwable $erro) {
                report($erro);
                $this->warn("Falha ao avisar o usuário #{$administrador->id}.");
            }
        }

        if (! $algum) {
            return 0;
        }

        // Controle interno: sem mexer em updated_at nem na trilha de ações.
        Despesa::query()->whereKey($paradas->modelKeys())->toBase()->update(['aprovacao_escalada_em' => $agora]);

        return $paradas->count();
    }
}
