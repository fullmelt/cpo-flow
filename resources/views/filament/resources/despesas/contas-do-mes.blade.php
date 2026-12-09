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
            <section
                class="cpo-grupo"
                x-data="{ aberto: true }"
                x-on:cpo-grupos.window="aberto = $event.detail.aberto"
                wire:key="grupo-{{ $this->filtro }}-{{ md5($grupo['nome']) }}"
            >
                <button type="button" class="cpo-grupo-topo" x-on:click="aberto = ! aberto" x-bind:aria-expanded="aberto">
                    <span class="cpo-quadrado" style="background: {{ $grupo['cor'] }}"></span>
                    <span class="cpo-grupo-nome">{{ mb_strtoupper($grupo['nome']) }}</span>
                    <span class="cpo-grupo-qtd">{{ count($grupo['despesas']) }} {{ count($grupo['despesas']) === 1 ? 'conta' : 'contas' }}</span>
                    <span class="cpo-grupo-total cpo-numero">{{ Dinheiro::formatar($grupo['total']) }}</span>
                    <x-filament::icon :icon="Heroicon::ChevronDown" class="cpo-icone cpo-seta-grupo" x-bind:class="{ 'cpo-seta-fechada': ! aberto }" />
                </button>

                <div class="cpo-barra cpo-barra-fina" aria-hidden="true">
                    <span style="width: {{ $grupo['percentualPago'] }}%; background: {{ $grupo['cor'] }}"></span>
                </div>

                <p class="cpo-grupo-resumo">
                    Pago <span class="cpo-numero">{{ Dinheiro::formatar($grupo['pago']) }}</span>
                    · Pendente <span class="cpo-numero">{{ Dinheiro::formatar($grupo['pendente']) }}</span>
                    @if ($grupo['atrasado'] > 0)
                        · <span class="cpo-vermelho">Atrasado <span class="cpo-numero">{{ Dinheiro::formatar($grupo['atrasado']) }}</span></span>
                    @endif
                </p>

                @php
                    $moviveis = $podeSelecionar
                        ? collect($grupo['despesas'])->filter(fn ($d) => $usuario->can('update', $d))->map(fn ($d) => (string) $d->id)->values()->all()
                        : [];
                    $grupoTodoMarcado = $moviveis !== [] && array_diff($moviveis, $this->selecionadas) === [];
                @endphp

                <div x-show="aberto" x-collapse>
                    <div class="cpo-rolagem">
                        <table class="cpo-contas">
                            <colgroup>
                                @if ($podeSelecionar)
                                    <col class="cpo-largura-selecao">
                                @endif
                                <col class="cpo-largura-circulo">
                                <col>
                                <col class="cpo-largura-data">
                                <col class="cpo-largura-tipo">
                                <col class="cpo-largura-status">
                                <col class="cpo-largura-valor">
                                <col class="cpo-largura-acoes">
                            </colgroup>
                            <thead>
                                <tr>
                                    @if ($podeSelecionar)
                                        <th class="cpo-col-selecao">
                                            @if ($moviveis !== [])
                                                <input
                                                    type="checkbox"
                                                    class="cpo-caixa"
                                                    title="Marcar as contas de {{ $grupo['nome'] }}"
                                                    aria-label="Marcar todas as contas de {{ $grupo['nome'] }}"
                                                    @checked($grupoTodoMarcado)
                                                    wire:click="selecionarGrupo(@js($moviveis))"
                                                >
                                            @endif
                                        </th>
                                    @endif
                                    <th class="cpo-col-circulo"><span class="cpo-sr">Pagar</span></th>
                                    <th>Conta</th>
                                    <th>Vencimento</th>
                                    <th>Tipo</th>
                                    <th>Status</th>
                                    <th class="cpo-direita">Valor</th>
                                    <th class="cpo-col-acoes"><span class="cpo-sr">Ações</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $comSecoes = collect($grupo['secoes'])->contains(fn ($secao) => $secao['nome'] !== null); @endphp
                                @foreach ($grupo['secoes'] as $secao)
                                @if ($comSecoes)
                                    @php
                                        $nomeDaSecao = $secao['nome'] ?? 'Sem subcategoria';
                                        $moviveisDaSecao = array_values(array_intersect($moviveis, array_map(fn ($d) => (string) $d->id, $secao['despesas'])));
                                    @endphp
                                    <tr class="cpo-secao" wire:key="secao-{{ $grupo['nome'] }}-{{ $nomeDaSecao }}">
                                        @if ($podeSelecionar)
                                            <td class="cpo-col-selecao">
                                                @if ($moviveisDaSecao !== [])
                                                    <input
                                                        type="checkbox"
                                                        class="cpo-caixa"
                                                        title="Marcar as contas de {{ $nomeDaSecao }}"
                                                        aria-label="Marcar todas as contas de {{ $nomeDaSecao }}"
                                                        @checked(array_diff($moviveisDaSecao, $this->selecionadas) === [])
                                                        wire:click="selecionarGrupo(@js($moviveisDaSecao))"
                                                    >
                                                @endif
                                            </td>
                                        @endif
                                        <td></td>
                                        <th scope="rowgroup" colspan="4" class="cpo-secao-nome">
                                            {{ $nomeDaSecao }}
                                            <span class="cpo-secao-qtd">{{ count($secao['despesas']) }} {{ count($secao['despesas']) === 1 ? 'conta' : 'contas' }}</span>
                                        </th>
                                        <td class="cpo-direita cpo-numero cpo-nowrap">{{ Dinheiro::formatar($secao['total']) }}</td>
                                        <td></td>
                                    </tr>
                                @endif
                                @foreach ($secao['despesas'] as $despesa)
                                    @php
                                        $podeMover = $podeSelecionar && $usuario->can('update', $despesa);
                                        $situacao = ContasDoMes::situacao($despesa);
                                        $valor = ContasDoMes::valorExibido($despesa);
                                        $podePagar = $usuario->can('registrarPagamento', $despesa);
                                        $podeCancelar = $usuario->can('cancelar', $despesa);
                                        $detalhes = array_filter([$despesa->fornecedor?->nome]);
                                        $motivoSemPagar = match (true) {
                                            $despesa->situacao === SituacaoDespesa::AguardandoValor => 'Falta o valor para pagar',
                                            $despesa->aprovacao === SituacaoAprovacao::Pendente => 'Esperando aprovação',
                                            $despesa->aprovacao === SituacaoAprovacao::Recusada => 'Recusada: corrija antes de pagar',
                                            default => 'Seu perfil não registra pagamentos',
                                        };
                                    @endphp
                                    <tr wire:key="despesa-{{ $despesa->id }}" @class(['cpo-linha-paga' => $situacao['chave'] === 'paga'])>
                                        @if ($podeSelecionar)
                                            <td class="cpo-col-selecao">
                                                @if ($podeMover)
                                                    <input
                                                        type="checkbox"
                                                        class="cpo-caixa"
                                                        value="{{ $despesa->id }}"
                                                        aria-label="Marcar {{ $despesa->descricao }}"
                                                        wire:model.live="selecionadas"
                                                    >
                                                @endif
                                            </td>
                                        @endif
                                        <td class="cpo-col-circulo">
                                            @if ($situacao['chave'] === 'paga')
                                                <span
                                                    class="cpo-circulo cpo-circulo-pago"
                                                    title="Paga em {{ $despesa->pagamentoValido?->pago_em?->format('d/m/Y') }}"
                                                >
                                                    <x-filament::icon :icon="Heroicon::Check" class="cpo-icone-pequeno" />
                                                    <span class="cpo-sr">Paga</span>
                                                </span>
                                            @elseif ($podePagar)
                                                <button
                                                    type="button"
                                                    class="cpo-circulo cpo-circulo-pagar"
                                                    title="Registrar pagamento"
                                                    wire:click="mountAction('registrarPagamento', @js(['despesa' => $despesa->id]))"
                                                >
                                                    <x-filament::icon :icon="Heroicon::Check" class="cpo-icone-pequeno" />
                                                    <span class="cpo-sr">Registrar pagamento de {{ $despesa->descricao }}</span>
                                                </button>
                                            @else
                                                <span class="cpo-circulo cpo-circulo-bloqueado" title="{{ $motivoSemPagar }}">
                                                    <span class="cpo-sr">{{ $motivoSemPagar }}</span>
                                                </span>
                                            @endif
                                        </td>
                                        <td class="cpo-col-conta">
                                            <a href="{{ \App\Filament\Resources\Despesas\DespesaResource::getUrl('view', ['record' => $despesa]) }}" class="cpo-conta">
                                                {{ $despesa->descricao }}
                                            </a>
                                            @if ($detalhes !== [])
                                                <span class="cpo-conta-detalhe">{{ implode(' · ', $detalhes) }}</span>
                                            @endif
                                        </td>
                                        <td @class(['cpo-numero', 'cpo-nowrap', 'cpo-vermelho' => $situacao['chave'] === 'atrasada'])>
                                            {{ $despesa->vencimento->format('d/m/Y') }}
                                        </td>
                                        <td class="cpo-nowrap cpo-tipo">{{ ContasDoMes::tipo($despesa) }}</td>
                                        <td><span class="cpo-etiqueta cpo-etiqueta-{{ $situacao['chave'] }}">{{ $situacao['rotulo'] }}</span></td>
                                        <td class="cpo-direita cpo-numero cpo-nowrap cpo-valor-linha">
                                            {{ $valor === null ? '—' : Dinheiro::formatar($valor) }}
                                        </td>
                                        <td class="cpo-col-acoes">
                                            <a
                                                href="{{ $this->linkDaDespesa($despesa) }}"
                                                class="cpo-icone-botao"
                                                title="{{ $usuario->can('update', $despesa) ? 'Editar' : 'Ver' }}"
                                            >
                                                <x-filament::icon :icon="$usuario->can('update', $despesa) ? Heroicon::OutlinedPencilSquare : Heroicon::OutlinedEye" class="cpo-icone" />
                                                <span class="cpo-sr">{{ $usuario->can('update', $despesa) ? 'Editar' : 'Ver' }} {{ $despesa->descricao }}</span>
                                            </a>
                                            @if ($podeCancelar)
                                                <button
                                                    type="button"
                                                    class="cpo-icone-botao cpo-icone-perigo"
                                                    title="Cancelar despesa"
                                                    wire:click="mountAction('cancelar', @js(['despesa' => $despesa->id]))"
                                                >
                                                    <x-filament::icon :icon="Heroicon::OutlinedTrash" class="cpo-icone" />
                                                    <span class="cpo-sr">Cancelar {{ $despesa->descricao }}</span>
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    @if ($podeSelecionar)
                                        <td></td>
                                    @endif
                                    <td></td>
                                    <td colspan="4">Total da categoria</td>
                                    <td class="cpo-direita cpo-numero cpo-nowrap">{{ Dinheiro::formatar($grupo['total']) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </section>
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
