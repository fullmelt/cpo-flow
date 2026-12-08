@php
    use App\Planilhas\Cadastros;
    use App\Support\Dinheiro;

    $entram = $previa?->queEntram() ?? [];
    $deFora = $previa?->queFicamDeFora() ?? [];
    $comAviso = array_values(array_filter($entram, fn ($linha) => $linha->avisos !== []));
    $titulos = [
        Cadastros::FORNECEDORES => 'Fornecedores',
        Cadastros::CATEGORIAS => 'Categorias',
        Cadastros::CENTROS_CUSTO => 'Centros de custo',
        Cadastros::CONTAS => 'Contas de pagamento',
    ];
    $data = fn ($valor) => $valor?->format('d/m/Y') ?? '—';
@endphp

@if ($previa)
    <dl class="cpo-resumo">
        <div><dt>Despesas que entram</dt><dd>{{ $previa->quantasEntram() }}</dd></div>
        <div><dt>Já pagas</dt><dd>{{ $previa->quantasPagas() }}</dd></div>
        <div><dt>Valor total</dt><dd>{{ Dinheiro::formatar($previa->totalCentavos()) }}</dd></div>
        <div><dt>Com erro</dt><dd @class(['cpo-erro' => $previa->quantasComErro() > 0])>{{ $previa->quantasComErro() }}</dd></div>
        <div><dt>Já existiam</dt><dd>{{ $previa->quantasDuplicadas() }}</dd></div>
    </dl>

    @if ($previa->quantasEntram() === 0)
        <x-filament::callout color="danger" icon="heroicon-o-exclamation-triangle" heading="Nenhuma linha pode ser importada">
            Corrija a planilha com o que a lista abaixo aponta e envie de novo, ou volte e confira as colunas.
        </x-filament::callout>
    @else
        <p style="font-size: .875rem; color: var(--gray-600)">
            Linhas com erro e as que já existiam no sistema ficam de fora.
            Despesas em aberto seguem a regra de aprovação, como as lançadas à mão. As que têm "Pago em" entram já pagas.
            Clique em <strong>Importar</strong> para gravar.
        </p>
    @endif

    @if (array_filter($previa->novos))
        <div class="cpo-bloco">
            <h3>Cadastros novos</h3>
            <p>Não existem no sistema e serão cadastrados. Se algum for só um nome escrito diferente, corrija na planilha para usar o cadastro que já existe.</p>
            <div class="cpo-novos">
                @foreach ($titulos as $tipo => $titulo)
                    @if ($previa->novos[$tipo] ?? [])
                        <div>
                            <strong>{{ $titulo }} ({{ count($previa->novos[$tipo]) }})</strong>
                            <ul>
                                @foreach (array_slice($previa->novos[$tipo], 0, 30) as $nome)
                                    <li>{{ $nome }}</li>
                                @endforeach
                                @if (count($previa->novos[$tipo]) > 30)
                                    <li>e mais {{ count($previa->novos[$tipo]) - 30 }}</li>
                                @endif
                            </ul>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endif

    @if ($deFora)
        <div class="cpo-bloco">
            <h3>Linhas que ficam de fora ({{ count($deFora) }})</h3>
            <div class="cpo-rolagem">
                <table class="cpo-tabela">
                    <thead><tr><th>Linha</th><th>Descrição</th><th>Motivo</th></tr></thead>
                    <tbody>
                        @foreach (array_slice($deFora, 0, 200) as $linha)
                            <tr>
                                <td>{{ $linha->numero }}</td>
                                <td>{{ $linha->descricao ?? '—' }}</td>
                                <td @class(['cpo-erro' => $linha->erros !== []])>{{ $linha->motivo() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (count($deFora) > 200)
                <p style="margin-top: .5rem">Mostrando as 200 primeiras.</p>
            @endif
        </div>
    @endif

    @if ($comAviso)
        <div class="cpo-bloco">
            <h3>Entram com aviso ({{ count($comAviso) }})</h3>
            <div class="cpo-rolagem">
                <table class="cpo-tabela">
                    <thead><tr><th>Linha</th><th>Descrição</th><th>Aviso</th></tr></thead>
                    <tbody>
                        @foreach (array_slice($comAviso, 0, 200) as $linha)
                            <tr>
                                <td>{{ $linha->numero }}</td>
                                <td>{{ $linha->descricao }}</td>
                                <td class="cpo-aviso">{{ implode(' ', $linha->avisos) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($entram)
        <div class="cpo-bloco">
            <h3>Como as despesas vão entrar</h3>
            <p>{{ count($entram) > 20 ? 'As 20 primeiras.' : 'Todas.' }}</p>
            <div class="cpo-rolagem">
                <table class="cpo-tabela">
                    <thead>
                        <tr>
                            <th>Linha</th>
                            <th>Descrição</th>
                            <th>Fornecedor</th>
                            <th>Categoria</th>
                            <th class="cpo-numero">Valor</th>
                            <th>Vencimento</th>
                            <th>Situação</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (array_slice($entram, 0, 20) as $linha)
                            <tr>
                                <td>{{ $linha->numero }}</td>
                                <td>{{ $linha->descricao }}</td>
                                <td>{{ $linha->fornecedor ?? '—' }}</td>
                                <td>{{ $linha->categoria ?? 'Categoria escolhida' }}</td>
                                <td class="cpo-numero">{{ Dinheiro::formatar($linha->valorCentavos) }}</td>
                                <td class="cpo-nowrap">{{ $data($linha->vencimento) }}</td>
                                <td class="cpo-nowrap">
                                    @if ($linha->paga())
                                        Paga em {{ $data($linha->pagoEm) }}
                                    @elseif ($linha->valorCentavos === null)
                                        Aguardando valor
                                    @else
                                        A pagar
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endif
