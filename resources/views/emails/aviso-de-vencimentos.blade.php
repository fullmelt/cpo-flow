@php($t = fn ($texto) => \App\Avisos\AvisoDeVencimento::texto($texto))
<x-mail::message>
# Olá, {{ $t($nome) }}!

@if ($aviso->totalAtrasadas > 0)
## {{ $aviso->totalAtrasadas === 1 ? '1 conta atrasada' : $aviso->totalAtrasadas.' contas atrasadas' }} · {{ \App\Support\Dinheiro::formatar($aviso->centavosAtrasadas) }}

<x-mail::table>
| Conta | Venceu | Valor |
| :--- | :--- | ---: |
@foreach ($aviso->atrasadas as $linha)
| [{{ $t($linha['descricao']) }}]({{ $linha['link'] }}){{ $linha['fornecedor'] ? ' · '.$t($linha['fornecedor']) : '' }}{{ $linha['observacao'] ? ' ('.$linha['observacao'].')' : '' }} | {{ $linha['vencimento'] }}, {{ $linha['quando'] }} | {{ $linha['valor'] }} |
@endforeach
</x-mail::table>

@if ($aviso->totalAtrasadas > $aviso->atrasadas->count())
E mais {{ $aviso->totalAtrasadas - $aviso->atrasadas->count() }} na [lista de atrasadas]({{ $atrasadas }}).
@endif
@endif

@if ($aviso->totalAVencer > 0)
## {{ $aviso->dias === 1 ? 'Vencem hoje e amanhã' : 'Vencem nos próximos '.$aviso->dias.' dias' }} · {{ \App\Support\Dinheiro::formatar($aviso->centavosAVencer) }}

<x-mail::table>
| Conta | Vence | Valor |
| :--- | :--- | ---: |
@foreach ($aviso->aVencer as $linha)
| [{{ $t($linha['descricao']) }}]({{ $linha['link'] }}){{ $linha['fornecedor'] ? ' · '.$t($linha['fornecedor']) : '' }}{{ $linha['observacao'] ? ' ('.$linha['observacao'].')' : '' }} | {{ $linha['vencimento'] }}, {{ $linha['quando'] }} | {{ $linha['valor'] }} |
@endforeach
</x-mail::table>

@if ($aviso->totalAVencer > $aviso->aVencer->count())
E mais {{ $aviso->totalAVencer - $aviso->aVencer->count() }} na [lista de despesas em aberto]({{ $emAberto }}).
@endif
@endif

<x-mail::button :url="$aviso->totalAtrasadas > 0 ? $atrasadas : $emAberto">
Abrir no CPO Flow
</x-mail::button>

Você recebe este aviso porque pediu em Minha conta. Para mudar a antecedência ou parar de receber, [abra Minha conta]({{ $conta }}).
</x-mail::message>
