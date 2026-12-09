<?php

namespace App\Filament\Resources\Despesas\Actions;

use App\Despesas\MudancaDeMes;
use App\Filament\Resources\Despesas\DespesaResource;
use App\Models\Despesa;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * "Mover para outro mês": o popup (escolha do mês) e a execução, iguais na tela
 * das contas do mês e na lista completa. A regra fica em Despesa::moverParaOMes().
 */
final class MoverDeMes
{
    /**
     * @param  Closure(): CarbonImmutable  $mesDeReferencia  O mês que a pessoa está vendo; o padrão é o seguinte a ele.
     * @return list<Select>
     */
    public static function campos(Closure $mesDeReferencia): array
    {
        return [
            Select::make('mes')
                ->label('Mover para')
                ->options(fn (): array => self::meses($mesDeReferencia()))
                ->default(fn (): string => $mesDeReferencia()->addMonthNoOverflow()->format('Y-m'))
                ->required()
                ->helperText('O vencimento vai para o mesmo dia do mês escolhido (ou o último dia, se o mês for mais curto). '
                    .'A competência, o mês a que a conta se refere, não muda.'),
        ];
    }

    /**
     * Um ano para trás e um para a frente do mês de referência.
     *
     * @return array<string, string> "2027-01" => "Janeiro 2027"
     */
    public static function meses(CarbonImmutable $referencia): array
    {
        $meses = [];

        for ($i = -12; $i <= 12; $i++) {
            $mes = $referencia->startOfMonth()->addMonthsNoOverflow($i);
            $meses[$mes->format('Y-m')] = self::nome($mes);
        }

        return $meses;
    }

    /**
     * Move as despesas e avisa o resultado.
     *
     * @param  Collection<int, Despesa>  $despesas
     */
    public static function executar(Collection $despesas, string $mes): MudancaDeMes
    {
        $destino = CarbonImmutable::createFromFormat('!Y-m', $mes);
        $resultado = MudancaDeMes::mover($despesas, $destino, auth()->user());
        $nome = mb_strtolower(self::nome($destino));

        $aviso = Notification::make()
            ->title(match ($resultado->movidas) {
                0 => 'Nenhuma conta foi movida',
                1 => "1 conta movida para {$nome}",
                default => "{$resultado->movidas} contas movidas para {$nome}",
            })
            ->body($resultado->ignoradas === [] ? null : 'Ficaram onde estavam: '.implode('; ', $resultado->ignoradas).'.')
            ->actions($resultado->movidas > 0 ? [
                Action::make('verMes')
                    ->label('Ver '.$nome)
                    ->url(DespesaResource::getUrl('index', ['mes' => $destino->format('Y-m')])),
            ] : []);

        match (true) {
            $resultado->movidas === 0 => $aviso->danger(),
            $resultado->ignoradas !== [] => $aviso->warning(),
            default => $aviso->success(),
        };

        $aviso->send();

        return $resultado;
    }

    private static function nome(CarbonImmutable $mes): string
    {
        return Str::ucfirst($mes->locale('pt_BR')->translatedFormat('F Y'));
    }
}
