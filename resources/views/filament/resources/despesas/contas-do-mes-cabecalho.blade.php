@php
    $contas = $this->contas();
    $mesMostrado = $contas->mes;
    $nomesDosMeses = array_map(
        fn (int $numero): string => ucfirst(\Carbon\CarbonImmutable::create(2000, $numero, 1)->locale('pt_BR')->translatedFormat('M')),
        range(1, 12),
    );
@endphp

<header class="cpo-topo">
    <h1 class="fi-header-heading cpo-topo-titulo">Despesas</h1>

    <nav
        class="cpo-mes"
        aria-label="Mês"
        x-data="{ aberto: false, ano: {{ $mesMostrado->year }} }"
        x-on:keydown.escape.window="aberto = false"
        wire:key="navegador-{{ $mesMostrado->format('Y-m') }}"
    >
        <button type="button" class="cpo-mes-seta" wire:click="mesAnterior" title="Mês anterior" aria-label="Mês anterior">
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ChevronLeft" class="cpo-icone" />
        </button>

        <button
            type="button"
            class="cpo-mes-atual"
            x-on:click="aberto = ! aberto; ano = {{ $mesMostrado->year }}"
            x-bind:aria-expanded="aberto"
            aria-haspopup="true"
        >
            <span>{{ $contas->nomeDoMes() }}</span>
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ChevronDown" class="cpo-icone-pequeno" />
        </button>

        <button type="button" class="cpo-mes-seta" wire:click="proximoMes" title="Próximo mês" aria-label="Próximo mês">
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ChevronRight" class="cpo-icone" />
        </button>

        <div class="cpo-mes-seletor" x-show="aberto" x-cloak x-transition.opacity x-on:click.outside="aberto = false">
            <div class="cpo-mes-ano">
                <button type="button" class="cpo-mes-seta" x-on:click="ano--" aria-label="Ano anterior">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ChevronLeft" class="cpo-icone" />
                </button>
                <strong x-text="ano"></strong>
                <button type="button" class="cpo-mes-seta" x-on:click="ano++" aria-label="Próximo ano">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ChevronRight" class="cpo-icone" />
                </button>
            </div>

            <div class="cpo-mes-grade">
                @foreach ($nomesDosMeses as $indice => $nome)
                    @php($numero = sprintf('%02d', $indice + 1))
                    <button
                        type="button"
                        x-on:click="aberto = false; $wire.irParaMes(ano + '-{{ $numero }}')"
                        x-bind:class="{ 'cpo-mes-escolhido': ano === {{ $mesMostrado->year }} && '{{ $numero }}' === '{{ $mesMostrado->format('m') }}' }"
                    >{{ $nome }}</button>
                @endforeach
            </div>

            <button type="button" class="cpo-mes-hoje" x-on:click="aberto = false; $wire.mesAtual()">Ir para o mês atual</button>
        </div>
    </nav>

    <div class="cpo-topo-acoes">
        <x-filament::actions :actions="$this->getCachedHeaderActions()" />
    </div>
</header>
