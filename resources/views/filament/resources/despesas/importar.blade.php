<x-filament-panels::page>
    @include('filament.resources.despesas.importar-estilos')

    <form wire:submit="importar">
        {{ $this->form }}
    </form>

    @php($historico = $this->historico())

    @if ($historico->isNotEmpty())
        <x-filament::section
            heading="Planilhas já importadas"
            description="As dez mais recentes. Importar de novo a mesma planilha não duplica: o que já existe fica de fora."
            collapsible
            collapsed
        >
            <div class="cpo-rolagem">
                <table class="cpo-tabela">
                    <thead>
                        <tr>
                            <th>Arquivo</th>
                            <th>Importada em</th>
                            <th>Por</th>
                            <th class="cpo-numero">Despesas</th>
                            <th class="cpo-numero">Já pagas</th>
                            <th class="cpo-numero">De fora</th>
                            <th>Cadastros novos</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($historico as $planilha)
                            <tr>
                                <td>
                                    @if ($link = $this->linkDoArquivo($planilha))
                                        <x-filament::link :href="$link" target="_blank">{{ $planilha->nome_arquivo }}</x-filament::link>
                                    @else
                                        {{ $planilha->nome_arquivo }}
                                    @endif
                                </td>
                                <td>{{ $planilha->created_at->format('d/m/Y H:i') }}</td>
                                <td>{{ $planilha->importador?->name ?? '—' }}</td>
                                <td class="cpo-numero">
                                    <x-filament::link :href="$this->linkDasDespesas($planilha)">{{ $planilha->despesas_criadas }}</x-filament::link>
                                </td>
                                <td class="cpo-numero">{{ $planilha->despesas_pagas }}</td>
                                <td class="cpo-numero">
                                    @if ($planilha->linhas_ignoradas > 0)
                                        <details>
                                            <summary>{{ $planilha->linhas_ignoradas }}</summary>
                                            <ul class="cpo-motivos">
                                                @foreach (array_slice($planilha->ignoradas ?? [], 0, 50) as $ignorada)
                                                    <li>Linha {{ $ignorada['linha'] }}: {{ $ignorada['motivo'] }}</li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td>{{ $planilha->resumoDosCadastros() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
