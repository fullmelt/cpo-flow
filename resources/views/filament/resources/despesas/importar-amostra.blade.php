@if ($planilha)
    <div class="cpo-bloco" style="margin-top: 0">
        <h3>Primeiras linhas da planilha</h3>
        <div class="cpo-rolagem">
            <table class="cpo-tabela">
                <thead>
                    <tr>
                        <th>Linha</th>
                        @foreach ($planilha->cabecalhos as $cabecalho)
                            <th>{{ $cabecalho }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_slice($planilha->linhas, 0, 3) as $linha)
                        <tr>
                            <td>{{ $linha['numero'] }}</td>
                            @foreach ($planilha->cabecalhos as $indice => $cabecalho)
                                <td class="cpo-nowrap">{{ \Illuminate\Support\Str::limit((string) \App\Planilhas\Valores::texto($linha['valores'][$indice] ?? null), 40) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p style="margin-top: .5rem">{{ count($planilha->linhas) }} {{ count($planilha->linhas) === 1 ? 'linha' : 'linhas' }} com dados.</p>
    </div>
@endif
