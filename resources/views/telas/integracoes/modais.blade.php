{{-- Configurar uma integração. Os campos vêm do conector (App\Integracoes\CampoDeIntegracao), montados pelo integracoes.js. --}}
<dialog id="dlg-integracao" class="folha" aria-labelledby="dlg-integracao-t">
  <form id="form-integracao" novalidate autocomplete="off">
    <x-folha-cab id="dlg-integracao" titulo="Configurar" />
    <div class="folha-corpo">
      <p class="folha-texto" id="int-descricao"></p>

      <div class="campo">
        <label class="caixa"><input type="checkbox" name="ativa" value="1"> Ativa</label>
        <p class="dica" id="int-texto-ativa"></p>
        <p class="erro" data-erro="ativa"></p>
      </div>

      <fieldset class="grupo-form">
        <legend>Credenciais</legend>
        <p class="dica" id="int-cred-dica"></p>
        <div id="int-credenciais"></div>
      </fieldset>

      <fieldset class="grupo-form" id="int-config-grupo">
        <legend>Configuração</legend>
        <div id="int-configuracao"></div>
      </fieldset>

      <div class="teste-conexao" id="int-teste" role="status" aria-live="polite" hidden></div>
    </div>
    <footer class="folha-rodape">
      <button type="button" class="btn btn-sec" data-acao="testar">Testar conexão</button>
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
      <button type="submit" class="btn btn-pri">Salvar</button>
    </footer>
  </form>
</dialog>
