{{-- Peças de toda tela nova (public/js/tela.js): aviso, confirmação, cadastro rápido do "+" e menu. --}}
<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>

<dialog id="dlg-cadastro" class="folha folha-p" aria-labelledby="dlg-cadastro-t">
  <form id="form-cadastro" novalidate>
    <x-folha-cab id="dlg-cadastro" titulo="Cadastrar" />
    <div class="folha-corpo">
      <input type="hidden" name="cadastro">
      <div class="campo">
        <label for="cad-nome">Nome</label>
        <input id="cad-nome" name="nome" type="text" maxlength="255" autocomplete="off" required>
        <p class="erro" data-erro="nome"></p>
      </div>
      <div class="campo" data-so="fornecedores">
        <label for="cad-documento">CNPJ ou CPF <span class="opcional">opcional</span></label>
        <input id="cad-documento" name="documento" type="text" maxlength="20" autocomplete="off" inputmode="numeric">
        <p class="erro" data-erro="documento"></p>
      </div>
      <div class="campo" data-so="centros-de-custo">
        <label for="cad-codigo">Código <span class="opcional">opcional</span></label>
        <input id="cad-codigo" name="codigo" type="text" maxlength="30" autocomplete="off">
        <p class="erro" data-erro="codigo"></p>
      </div>
      <div class="campo" data-so="contas-de-pagamento">
        <label for="cad-tipo">Tipo</label>
        <select id="cad-tipo" name="tipo"></select>
        <p class="erro" data-erro="tipo"></p>
      </div>
    </div>
    <footer class="folha-rodape">
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
      <button type="submit" class="btn btn-pri">Cadastrar</button>
    </footer>
  </form>
</dialog>

<dialog id="dlg-confirmar" class="folha folha-p" aria-labelledby="dlg-confirmar-t" aria-describedby="dlg-confirmar-txt">
  <div class="folha-corpo confirmar">
    <h2 id="dlg-confirmar-t"></h2>
    <p id="dlg-confirmar-txt"></p>
    <div id="dlg-confirmar-lista" hidden></div>
  </div>
  <footer class="folha-rodape">
    <span class="espaco"></span>
    <button type="button" class="btn btn-sec" data-resposta="nao">Voltar</button>
    <button type="button" class="btn btn-pri" data-resposta="sim" id="dlg-confirmar-ok">Confirmar</button>
  </footer>
</dialog>

@include('telas.menu', ['atual' => $atual ?? null])
