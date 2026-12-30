@php($t = fn ($texto) => \App\Avisos\AvisoDeVencimento::texto($texto))
<x-mail::message>
# Olá, {{ $t($nome) }}!

{{ $total === 1 ? '1 despesa está parada' : $total.' despesas estão paradas' }} na aprovação há mais de {{ $horas }} horas · {{ \App\Support\Dinheiro::formatar($centavos) }}. Sem aprovação, elas não podem ser pagas.

<x-mail::table>
| Despesa | Vence | Valor |
| :--- | :--- | ---: |
@foreach ($linhas as $linha)
| [{{ $t($linha['descricao']) }}]({{ $linha['detalhe'] }}){{ $linha['fornecedor'] ? ' · '.$t($linha['fornecedor']) : '' }}{{ $linha['alerta'] ? ' **('.$linha['alerta'].')**' : '' }}<br>esperando há {{ $linha['espera'] }} | {{ $linha['vencimento'] }} | {{ $linha['valor'] }} |
@endforeach
</x-mail::table>

@if ($total > count($linhas))
E mais {{ $total - count($linhas) }} na fila de aprovações.
@endif

<x-mail::button :url="$fila">
Abrir a fila de aprovações
</x-mail::button>

Cada despesa aparece neste aviso uma vez só. Para mudar o prazo ou desligar, [abra Perfis e permissões]({{ $perfis }}).
</x-mail::message>
