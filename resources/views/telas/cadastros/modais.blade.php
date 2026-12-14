@php($T = \App\Cadastros\TipoDeCadastro::class)
{{-- Criar e editar um cadastro do tipo da aba (só os campos dele). --}}
<dialog id="dlg-item" class="folha" aria-labelledby="dlg-item-t">
  <form id="form-item" novalidate>
    <x-folha-cab id="dlg-item" :titulo="$tipo->tituloDoNovo()" />
    <div class="folha-corpo">
      @if ($tipo === $T::CentrosDeCusto)
        <div class="grade-2">
          <div class="campo">
            <label for="item-codigo">Código <span class="opcional">opcional</span></label>
            <input id="item-codigo" name="codigo" type="text" maxlength="30" autocomplete="off">
            <p class="erro" data-erro="codigo"></p>
          </div>
          <div class="campo">
            <label for="item-nome">Nome</label>
            <input id="item-nome" name="nome" type="text" maxlength="255" autocomplete="off" required>
            <p class="erro" data-erro="nome"></p>
          </div>
        </div>
      @else
        <div class="campo">
          <label for="item-nome">Nome</label>
          <input id="item-nome" name="nome" type="text" maxlength="255" autocomplete="off" required
            @if ($tipo === $T::ContasDePagamento) placeholder="Ex.: Itaú conta corrente, Cartão corporativo" @endif>
          <p class="erro" data-erro="nome"></p>
        </div>
      @endif

      @if ($tipo === $T::Fornecedores)
        <div class="grade-2">
          <div class="campo">
            <label for="item-documento">CNPJ ou CPF <span class="opcional">opcional</span></label>
            <input id="item-documento" name="documento" type="text" maxlength="20" autocomplete="off" inputmode="numeric">
            <p class="erro" data-erro="documento"></p>
          </div>
          <div class="campo">
            <label for="item-telefone">Telefone <span class="opcional">opcional</span></label>
            <input id="item-telefone" name="telefone" type="text" maxlength="30" autocomplete="off" inputmode="tel">
            <p class="erro" data-erro="telefone"></p>
          </div>
        </div>
        <div class="campo">
          <label for="item-email">E-mail <span class="opcional">opcional</span></label>
          <input id="item-email" name="email" type="text" maxlength="255" autocomplete="off" inputmode="email">
          <p class="erro" data-erro="email"></p>
        </div>
      @endif

      @if ($tipo === $T::Categorias)
        <div class="campo">
          <label for="item-pai">Dentro de <span class="opcional">opcional</span></label>
          <select id="item-pai" name="paiId"></select>
          <p class="dica">Em branco, é uma categoria principal. Uma categoria com subcategorias pode ir para dentro de outra: elas vão junto.</p>
          <p class="erro" data-erro="paiId"></p>
        </div>
      @endif

      @if ($tipo === $T::ContasDePagamento)
        <div class="campo">
          <label for="item-tipo">Tipo</label>
          <select id="item-tipo" name="tipo" required></select>
          <p class="erro" data-erro="tipo"></p>
        </div>
      @endif

      @if ($tipo === $T::Fornecedores || $tipo === $T::ContasDePagamento)
        <div class="campo">
          <label for="item-obs">Observações <span class="opcional">opcional</span></label>
          <textarea id="item-obs" name="observacoes" rows="2" maxlength="5000"></textarea>
          <p class="erro" data-erro="observacoes"></p>
        </div>
      @endif

      <div class="campo">
        <label class="caixa"><input type="checkbox" name="ativo" value="1" checked> {{ in_array($tipo, [$T::Categorias, $T::ContasDePagamento], true) ? 'Ativa' : 'Ativo' }}</label>
        <p class="dica">{{ $tipo === $T::ContasDePagamento ? 'Inativa não aparece para novos pagamentos.' : ($tipo === $T::Categorias ? 'Inativa não aparece para novas despesas.' : 'Inativo não aparece para novas despesas.') }}</p>
      </div>
      <p class="folha-nota" id="item-uso" hidden></p>
    </div>
    <footer class="folha-rodape">
      @if ($tipo === $T::Categorias)
        <button type="button" class="btn btn-perigo-txt" data-acao="excluir-do-form" hidden>Excluir</button>
      @endif
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
      <button type="submit" class="btn btn-pri">Salvar</button>
    </footer>
  </form>
</dialog>

@if ($tipo === $T::Categorias)
  {{-- Excluir categoria: o que acontece e, se ela estiver em uso, para onde vão as despesas e recorrências. --}}
  <dialog id="dlg-excluir" class="folha folha-p" aria-labelledby="dlg-excluir-t">
    <form id="form-excluir" novalidate>
      <x-folha-cab id="dlg-excluir" titulo="Excluir categoria" />
      <div class="folha-corpo">
        <p id="excluir-txt"></p>
        <div class="campo" id="excluir-campo-destino" hidden>
          <label for="excluir-destino">Passar as despesas e recorrências para</label>
          <select id="excluir-destino" name="destinoId"></select>
          <p class="erro" data-erro="destinoId"></p>
        </div>
      </div>
      <footer class="folha-rodape">
        <span class="espaco"></span>
        <button type="button" class="btn btn-sec" data-fechar>Voltar</button>
        <button type="submit" class="btn btn-perigo">Excluir</button>
      </footer>
    </form>
  </dialog>
@endif
