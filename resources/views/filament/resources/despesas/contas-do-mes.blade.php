@php
    use App\Despesas\ContasDoMes;
    use App\Enums\SituacaoAprovacao;
    use App\Enums\SituacaoDespesa;
    use App\Support\Dinheiro;
    use Filament\Support\Icons\Heroicon;

    $contas = $this->contas();
    $quantidades = $contas->quantidadesPorFiltro();
    $grupos = $contas->grupos($this->filtro);
    $anteriores = $contas->atrasadasDeMesesAnteriores();
    $usuario = auth()->user();
    $podeSelecionar = $usuario->can('despesas.editar');
    $selecao = $podeSelecionar ? $this->resumoDaSelecao() : ['quantidade' => 0, 'centavos' => 0];
    $nomeDoMes = mb_strtolower($contas->nomeDoMes());
    $abas = [
        ContasDoMes::TODAS => 'Todas',
        ContasDoMes::PENDENTES => 'Pendentes',
        ContasDoMes::ATRASADAS => 'Atrasadas',
        ContasDoMes::PAGAS => 'Pagas',
    ];
    $vazioDoFiltro = [
        ContasDoMes::TODAS => "Nenhuma conta vence em {$nomeDoMes}.",
        ContasDoMes::PENDENTES => "Nada pendente em {$nomeDoMes}: tudo pago.",
        ContasDoMes::ATRASADAS => "Nenhuma conta atrasada em {$nomeDoMes}.",
        ContasDoMes::PAGAS => "Nenhuma conta paga em {$nomeDoMes} ainda.",
    ];
@endphp

<x-filament-panels::page>
    @include('filament.resources.despesas.contas-do-mes-estilos')

    <div class="cpo-controle" wire:key="controle-{{ $contas->mes->format('Y-m') }}">
        {{-- Resumo do mês --}}
        <div class="cpo-cartoes">
            <div class="cpo-cartao cpo-cartao-grande">
                <span class="cpo-rotulo">Total do mês</span>
                <strong class="cpo-valor cpo-valor-grande">{{ Dinheiro::formatar($contas->totalCentavos()) }}</strong>
                <span class="cpo-detalhe">
                    Pago <span class="cpo-numero">{{ Dinheiro::formatar($contas->pagoCentavos()) }}</span>
                    · falta <span class="cpo-numero">{{ Dinheiro::formatar($contas->pendenteCentavos()) }}</span>
                </span>
                <div
                    class="cpo-barra"
                    role="progressbar"
                    aria-label="Contas quitadas"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="{{ $contas->percentualQuitado() }}"
                >
                    <span style="width: {{ $contas->percentualQuitado() }}%"></span>
                </div>
                <span class="cpo-detalhe">
                    {{ $contas->percentualQuitado() }}% das despesas quitadas ·
                    {{ $contas->quantidadePagas() }} de {{ $contas->quantidade() }} {{ $contas->quantidade() === 1 ? 'conta' : 'contas' }}
                </span>
            </div>

            <div class="cpo-cartao">
                <span class="cpo-rotulo">Despesas</span>
                <strong class="cpo-valor">{{ $contas->quantidade() }}</strong>
                <span class="cpo-detalhe">{{ $contas->quantidade() === 1 ? 'lançamento' : 'lançamentos' }} no mês</span>
            </div>

            <div class="cpo-cartao">
                <span class="cpo-rotulo">Total pago</span>
                <strong class="cpo-valor cpo-verde">{{ Dinheiro::formatar($contas->pagoCentavos()) }}</strong>
                <span class="cpo-detalhe">{{ $contas->quantidadePagas() }} {{ $contas->quantidadePagas() === 1 ? 'conta paga' : 'contas pagas' }}</span>
            </div>

            <div class="cpo-cartao">
                <span class="cpo-rotulo">Total pendente</span>
                <strong class="cpo-valor cpo-amarelo">{{ Dinheiro::formatar($contas->pendenteCentavos()) }}</strong>
                @if ($contas->quantidadeAtrasadas() > 0)
                    <span class="cpo-detalhe cpo-vermelho">
                        <span class="cpo-numero">{{ Dinheiro::formatar($contas->atrasadoCentavos()) }}</span> em atraso ({{ $contas->quantidadeAtrasadas() }})
                    </span>
                @else
                    <span class="cpo-detalhe">nada em atraso</span>
                @endif
            </div>

            <div class="cpo-cartao">
                <span class="cpo-rotulo">Aguardando</span>
                <strong class="cpo-valor">{{ $contas->quantidadeAguardandoValor() + $contas->quantidadeAguardandoAprovacao() }}</strong>
                <span class="cpo-detalhe">
                    {{ $contas->quantidadeAguardandoValor() }} sem valor · {{ $contas->quantidadeAguardandoAprovacao() }} em aprovação
                </span>
            </div>
        </div>

        @if ($anteriores['quantidade'] > 0)
            <a href="{{ $this->linkDasAtrasadas() }}" class="cpo-alerta">
                <x-filament::icon :icon="Heroicon::OutlinedExclamationTriangle" class="cpo-icone" />
                <span>
                    {{ $anteriores['quantidade'] === 1 ? 'Há 1 conta atrasada' : "Há {$anteriores['quantidade']} contas atrasadas" }}
                    de meses anteriores (<span class="cpo-numero">{{ Dinheiro::formatar($anteriores['centavos']) }}</span>).
                    Elas não entram nos totais deste mês.
                </span>
                <span class="cpo-alerta-link">Ver atrasadas</span>
            </a>
        @endif

        {{-- Grupos por categoria --}}
        <div class="cpo-titulo-secao">
            <h2>Despesas por categoria</h2>

            <div class="cpo-titulo-acoes">
                @if ($grupos !== [])
                    <button type="button" class="cpo-botao" x-data x-on:click="$dispatch('cpo-grupos', { aberto: true })">Abrir tudo</button>
                    <button type="button" class="cpo-botao" x-data x-on:click="$dispatch('cpo-grupos', { aberto: false })">Recolher tudo</button>
                @endif
                @if ($link = $this->linkNovaCategoria())
                    <a href="{{ $link }}" class="cpo-botao">
                        <x-filament::icon :icon="Heroicon::OutlinedPlus" class="cpo-icone-pequeno" />
                        Categoria
                    </a>
                @endif
            </div>
        </div>

        <div class="cpo-abas" role="tablist" aria-label="Situação">
            @foreach ($abas as $chave => $rotulo)
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $this->filtro === $chave ? 'true' : 'false' }}"
                    @class(['cpo-aba', 'cpo-aba-ativa' => $this->filtro === $chave, 'cpo-aba-perigo' => $chave === ContasDoMes::ATRASADAS && $quantidades[$chave] > 0])
                    wire:click="filtrar('{{ $chave }}')"
                >
                    {{ $rotulo }} <span class="cpo-aba-qtd">{{ $quantidades[$chave] }}</span>
                </button>
            @endforeach
        </div>

        @forelse ($grupos as $grupo)
            @include('filament.resources.despesas.partes.card-categoria', ['grupo' => $grupo, 'nivel' => 0, 'pagina' => $this])
        @empty
            <div class="cpo-vazio">
                <x-filament::icon :icon="Heroicon::OutlinedReceiptPercent" class="cpo-icone-vazio" />
                <p>{{ $vazioDoFiltro[$this->filtro] }}</p>
                @if ($this->filtro === ContasDoMes::TODAS && \App\Filament\Resources\Despesas\DespesaResource::canCreate())
                    <a href="{{ \App\Filament\Resources\Despesas\DespesaResource::getUrl('create') }}" class="cpo-botao">
                        <x-filament::icon :icon="Heroicon::OutlinedPlus" class="cpo-icone-pequeno" />
                        Nova despesa
                    </a>
                @endif
            </div>
        @endforelse

        {{-- Contas marcadas: barra presa embaixo, com o que dá para fazer com elas --}}
        @if ($selecao['quantidade'] > 0)
            <div class="cpo-selecao" role="region" aria-label="Contas marcadas">
                <span class="cpo-selecao-texto">
                    <strong>{{ $selecao['quantidade'] }} {{ $selecao['quantidade'] === 1 ? 'conta marcada' : 'contas marcadas' }}</strong>
                    · <span class="cpo-numero">{{ Dinheiro::formatar($selecao['centavos']) }}</span>
                </span>
                <div class="cpo-selecao-acoes">
                    {{ $this->moverDeMesAction }}
                    <button type="button" class="cpo-botao cpo-botao-escuro" wire:click="limparSelecao">Limpar</button>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
