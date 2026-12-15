<?php

namespace App\Console\Commands;

use App\Avisos\AvisoDeVencimento;
use App\Models\User;
use App\Notifications\AvisoDeVencimentos;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Manda o aviso de vencimento a quem pediu em Minha conta. Uma vez por dia por
 * pessoa (rodar de novo no mesmo dia não repete) e só quando há conta atrasada
 * ou a vencer.
 */
class AvisarVencimentos extends Command
{
    protected $signature = 'cpo:avisar-vencimentos {--data= : Dia de referência (AAAA-MM-DD), para testes}';

    protected $description = 'Manda por e-mail as contas atrasadas e a vencer a quem pediu o aviso';

    public function handle(): int
    {
        $hoje = $this->option('data') ? Carbon::parse((string) $this->option('data'))->startOfDay() : today();
        $avisos = [];
        $enviados = 0;

        User::query()
            ->where('ativo', true)
            ->whereNotNull('aviso_vencimento_dias')
            ->where(fn ($q) => $q->whereNull('aviso_vencimento_enviado_em')->orWhereDate('aviso_vencimento_enviado_em', '<', $hoje))
            ->orderBy('id')
            ->each(function (User $usuario) use ($hoje, &$avisos, &$enviados): void {
                if (! AvisoDeVencimento::podeReceber($usuario)) {
                    return;
                }

                $dias = (int) $usuario->aviso_vencimento_dias;
                $aviso = $avisos[$dias] ??= AvisoDeVencimento::montar($dias, $hoje);

                if (! $aviso->vazio()) {
                    try {
                        $usuario->notify(new AvisoDeVencimentos($aviso));
                        $enviados++;
                    } catch (Throwable $erro) {
                        // Sem marcar o envio: a próxima rodada tenta de novo. O e-mail da pessoa não vai para o log.
                        report($erro);
                        $this->warn("Falha ao avisar o usuário #{$usuario->id}.");

                        return;
                    }
                }

                // Marca o dia sem passar pela trilha de ações (é controle interno, não mudança de cadastro).
                $usuario->forceFill(['aviso_vencimento_enviado_em' => $hoje->toDateString()])->saveQuietly();
            });

        $this->info("Avisos enviados: {$enviados}.");

        return self::SUCCESS;
    }
}
