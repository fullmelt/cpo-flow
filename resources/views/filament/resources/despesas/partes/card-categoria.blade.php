@php
    use App\Despesas\ContasDoMes;
    use App\Enums\SituacaoAprovacao;
    use App\Enums\SituacaoDespesa;
    use App\Support\Dinheiro;
    use Filament\Support\Icons\Heroicon;

    /**
     * Um card de categoria: as contas lançadas nela e, embaixo, os cards das
     * subcategorias, com o mesmo desenho (este arquivo se inclui de novo).
     *
     * @var array $grupo  ContasDoMes::grupos()
     * @var int $nivel  0 no card de cima
     * @var \App\Filament\Resources\Despesas\Pages\ContasDoMesPage $pagina
     */
    $quantidade = count($grupo['despesas']);
    $moviveis = $podeSelecionar
        ? collect($grupo['diretas'])->filter(fn ($d) => $usuario->can('update', $d))->map(fn ($d) => (string) $d->id)->values()->all()
        : [];
    $tudoMarcado = $moviveis !== [] && array_diff($moviveis, $pagina->selecionadas) === [];
@endphp

<section
    @class(['cpo-grupo', 'cpo-grupo-dentro' => $nivel > 0])
    x-data="{ aberto: true }"
    x-on:cpo-grupos.window="aberto = $event.detail.aberto"
    wire:key="grupo-{{ $pagina->filtro }}-{{ $grupo['id'] }}"
>
    <button type="button" class="cpo-grupo-topo" x-on:click="aberto = ! aberto" x-bind:aria-expanded="aberto">
        <span class="cpo-quadrado" style="background: {{ $grupo['cor'] }}"></span>
        <span class="cpo-grupo-nome">{{ mb_strtoupper($grupo['nome']) }}</span>
        <span class="cpo-grupo-qtd">{{ $quantidade }} {{ $quantidade === 1 ? 'conta' : 'contas' }}</span>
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

    <div x-show="aberto" x-collapse>
        @if ($grupo['diretas'] !== [])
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
                                            @checked($tudoMarcado)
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
                @foreach ($grupo['diretas'] as $despesa)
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
                                href="{{ $pagina->linkDaDespesa($despesa) }}"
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
                    </tbody>
                    @if ($grupo['filhos'] === [])
                        <tfoot>
                            <tr>
                                @if ($podeSelecionar)
                                    <td></td>
                                @endif
                                <td></td>
                                <td colspan="4">Total {{ $nivel === 0 ? 'da categoria' : 'de '.$grupo['nome'] }}</td>
                                <td class="cpo-direita cpo-numero cpo-nowrap">{{ Dinheiro::formatar($grupo['total']) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endif

        @if ($grupo['filhos'] !== [])
            <div class="cpo-grupo-filhos">
                @foreach ($grupo['filhos'] as $filho)
                    @include('filament.resources.despesas.partes.card-categoria', ['grupo' => $filho, 'nivel' => $nivel + 1])
                @endforeach
            </div>

            <div class="cpo-grupo-rodape">
                <span>Total {{ $nivel === 0 ? 'da categoria' : 'de '.$grupo['nome'] }}</span>
                <span class="cpo-numero">{{ Dinheiro::formatar($grupo['total']) }}</span>
            </div>
        @endif
    </div>
</section>
