@php($t = fn ($texto) => \App\Avisos\AvisoDeVencimento::texto($texto))
<x-mail::message>
# Olá, {{ $t($nome) }}!

{{ $total === 1 ? '1 despesa espera' : $total.' despesas esperam' }} sua aprovação há mais de {{ $horas }} horas · {{ \App\Support\Dinheiro::formatar($centavos) }}.

<x-mail::table>
| Despesa | Vence | Valor | |
| :--- | :--- | ---: | :--- |
@foreach ($linhas as $linha)
| [{{ $t($linha['descricao']) }}]({{ $linha['detalhe'] }}){{ $linha['fornecedor'] ? ' · '.$t($linha['fornecedor']) : '' }}{{ $linha['alerta'] ? ' **('.$linha['alerta'].')**' : '' }}<br>esperando há {{ $linha['espera'] }} | {{ $linha['vencimento'] }} | {{ $linha['valor'] }} | @if ($linha['link'])[Decidir sem entrar]({{ $linha['link'] }})@endif |
@endforeach
</x-mail::table>

@if ($total > count($linhas))
E mais {{ $total - count($linhas) }} na fila de aprovações.
@endif

<x-mail::button :url="$fila">
Abrir a fila de aprovações
</x-mail::button>

@if ($comLink)
"Decidir sem entrar" abre a despesa para você aprovar ou recusar sem fazer login. O link vale {{ \App\Aprovacao\Lembretes::HORAS_DO_LINK }} horas, é só seu e deixa de valer se a despesa mudar. Não encaminhe este e-mail.
@endif

Você recebe este lembrete porque aprova despesas no CPO Flow. Quem configura os lembretes é o administrador, em Perfis e permissões.
</x-mail::message>
