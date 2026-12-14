{{-- Detalhe da fatura e as ações da conferência. Os dados vêm do faturas.js. --}}
<dialog id="dlg-fatura" class="folha" aria-labelledby="dlg-fatura-t">
  <form method="dialog" id="form-fatura">
    <x-folha-cab id="dlg-fatura" titulo="Fatura" />
    <div class="folha-corpo" id="fatura-corpo"></div>
    <footer class="folha-rodape" id="fatura-rodape"></footer>
  </form>
</dialog>

<dialog id="dlg-lancar" class="folha folha-p" aria-labelledby="dlg-lancar-t">
  <form id="form-lancar" novalidate>
    <x-folha-cab id="dlg-lancar" titulo="Lançar em despesa" />
    <div class="folha-corpo">
      <p class="folha-texto">O valor e o vencimento abaixo vão para a despesa escolhida, e o PDF vira anexo dela.</p>
      <div class="campo">
        <label for="lan-despesa">Despesa</label>
        <select id="lan-despesa" name="despesaId" required></select>
        <p class="dica">Despesas em aberto. As do fornecedor da fatura e as que aguardam valor aparecem primeiro.</p>
        <p class="erro" data-erro="despesaId"></p>
      </div>
      <div class="grade-2">
        <x-campo-moeda id="lan-valor" nome="valor" rotulo="Valor" />
        <div class="campo">
          <label for="lan-vencimento">Vencimento</label>
          <input id="lan-vencimento" name="vencimento" type="date" required>
          <p class="erro" data-erro="vencimento"></p>
        </div>
      </div>
    </div>
    <footer class="folha-rodape">
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Voltar</button>
      <button type="submit" class="btn btn-pri">Lançar</button>
    </footer>
  </form>
</dialog>

<dialog id="dlg-criar" class="folha" aria-labelledby="dlg-criar-t">
  <form id="form-criar" novalidate>
    <x-folha-cab id="dlg-criar" titulo="Criar despesa com esta fatura" />
    <div class="folha-corpo">
      <p class="folha-texto">Use quando não existe uma despesa esperando esta fatura. O PDF vira anexo da despesa criada.</p>
      <div class="campo">
        <label for="cri-descricao">Descrição</label>
        <input id="cri-descricao" name="descricao" type="text" maxlength="255" autocomplete="off" required>
        <p class="erro" data-erro="descricao"></p>
      </div>
      <div class="campo">
        <label for="cri-fornecedor">Fornecedor <span class="opcional">opcional</span></label>
        <div class="com-mais">
          <select id="cri-fornecedor" name="fornecedorId"></select>
          <button type="button" class="btn btn-sec" data-acao="cadastro-rapido" data-tipo="fornecedores" data-alvo="cri-fornecedor" title="Cadastrar fornecedor" aria-label="Cadastrar fornecedor" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          </button>
        </div>
        <p class="erro" data-erro="fornecedorId"></p>
      </div>
      <div class="campo">
        <label for="cri-categoria">Categoria</label>
        <select id="cri-categoria" name="categoriaId" required></select>
        <p class="dica-sugestao" id="cri-sugestao" hidden></p>
        <p class="erro" data-erro="categoriaId"></p>
      </div>
      <div class="campo">
        <label for="cri-centro">Centro de custo <span class="opcional">opcional</span></label>
        <div class="com-mais">
          <select id="cri-centro" name="centroCustoId"></select>
          <button type="button" class="btn btn-sec" data-acao="cadastro-rapido" data-tipo="centros-de-custo" data-alvo="cri-centro" title="Cadastrar centro de custo" aria-label="Cadastrar centro de custo" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          </button>
        </div>
        <p class="erro" data-erro="centroCustoId"></p>
      </div>
      <div class="grade-2">
        <x-campo-moeda id="cri-valor" nome="valor" rotulo="Valor" />
        <div class="campo">
          <label for="cri-vencimento">Vencimento</label>
          <input id="cri-vencimento" name="vencimento" type="date" required>
          <p class="erro" data-erro="vencimento"></p>
        </div>
        <div class="campo">
          <label for="cri-competencia">Competência <span class="opcional">opcional</span></label>
          <input id="cri-competencia" name="competencia" type="month">
          <p class="dica">Em branco: o mês de referência da fatura, ou o do vencimento.</p>
          <p class="erro" data-erro="competencia"></p>
        </div>
      </div>
    </div>
    <footer class="folha-rodape">
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Voltar</button>
      <button type="submit" class="btn btn-pri">Criar despesa</button>
    </footer>
  </form>
</dialog>

<dialog id="dlg-descartar" class="folha folha-p" aria-labelledby="dlg-descartar-t">
  <form id="form-descartar" novalidate>
    <x-folha-cab id="dlg-descartar" titulo="Descartar fatura" />
    <div class="folha-corpo">
      <p class="folha-texto">A fatura sai da fila e não vira despesa. Ela continua no histórico, com o motivo.</p>
      <div class="campo">
        <label for="des-motivo">Motivo</label>
        <textarea id="des-motivo" name="motivo" rows="3" maxlength="1000" required placeholder="Ex.: arquivo errado, fatura já lançada à mão"></textarea>
        <p class="erro" data-erro="motivo"></p>
      </div>
    </div>
    <footer class="folha-rodape">
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Voltar</button>
      <button type="submit" class="btn btn-perigo">Descartar</button>
    </footer>
  </form>
</dialog>
