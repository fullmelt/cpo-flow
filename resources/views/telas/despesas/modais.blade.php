@php($aceitos = implode(',', \App\Support\Arquivos::TIPOS_ACEITOS))
<!-- Despesa (nova ou editar) -->
<dialog id="dlg-despesa" class="folha" aria-labelledby="dlg-despesa-t">
  <form id="form-despesa" novalidate>
    <x-folha-cab id="dlg-despesa" titulo="Nova despesa" />
    <div class="folha-corpo">
      <input type="hidden" name="id">
      <div class="nota-recusa" id="desp-recusa" hidden></div>

      <div class="campo">
        <label for="desp-descricao">Descrição</label>
        <input id="desp-descricao" name="descricao" type="text" maxlength="255" autocomplete="off" required placeholder="Ex.: Licença do Google Workspace">
        <p class="erro" data-erro="descricao"></p>
      </div>

      <div class="campo">
        <label for="desp-fornecedor">Fornecedor <span class="opcional">opcional</span></label>
        <div class="com-mais">
          <select id="desp-fornecedor" name="fornecedorId"></select>
          <button type="button" class="btn btn-sec" data-acao="cadastro-rapido" data-tipo="fornecedores" data-alvo="desp-fornecedor" title="Cadastrar fornecedor" aria-label="Cadastrar fornecedor" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          </button>
        </div>
        <p class="erro" data-erro="fornecedorId"></p>
      </div>

      <div class="campo">
        <label for="desp-categoria">Categoria</label>
        <select id="desp-categoria" name="categoriaId" required></select>
        <p class="dica-sugestao" id="desp-sugestao" hidden></p>
        <p class="erro" data-erro="categoriaId"></p>
      </div>

      <div class="grade-2">
        <x-campo-moeda id="desp-valor" nome="valor" rotulo="Valor" :obrigatorio="false" />
        <div class="campo">
          <label for="desp-vencimento">Vencimento</label>
          <input id="desp-vencimento" name="vencimento" type="date" required>
          <p class="erro" data-erro="vencimento"></p>
        </div>
      </div>
      <p class="folha-nota">Sem valor, a conta fica “Sem valor” até alguém preencher (útil para conta que ainda não chegou).</p>

      <div class="grade-2">
        <div class="campo">
          <label for="desp-centro">Centro de custo <span class="opcional">opcional</span></label>
          <div class="com-mais">
            <select id="desp-centro" name="centroCustoId"></select>
            <button type="button" class="btn btn-sec" data-acao="cadastro-rapido" data-tipo="centros-de-custo" data-alvo="desp-centro" title="Cadastrar centro de custo" aria-label="Cadastrar centro de custo" hidden>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            </button>
          </div>
          <p class="erro" data-erro="centroCustoId"></p>
        </div>
        <div class="campo">
          <label for="desp-documento">Nº do documento <span class="opcional">opcional</span></label>
          <input id="desp-documento" name="numeroDocumento" type="text" maxlength="60" autocomplete="off" placeholder="Nota, boleto, fatura">
          <p class="erro" data-erro="numeroDocumento"></p>
        </div>
      </div>

      <div class="campo">
        <label for="desp-competencia">Competência <span class="opcional">opcional</span></label>
        <input id="desp-competencia" name="competencia" type="month" placeholder="AAAA-MM">
        <p class="dica">Mês a que a despesa se refere. Em branco, vale o mês do vencimento.</p>
        <p class="erro" data-erro="competencia"></p>
      </div>

      <div class="campo">
        <label for="desp-obs">Observações <span class="opcional">opcional</span></label>
        <textarea id="desp-obs" name="observacoes" rows="2" maxlength="5000"></textarea>
        <p class="erro" data-erro="observacoes"></p>
      </div>

      <div class="campo">
        <label for="desp-anexos">Anexos <span class="opcional">opcional</span></label>
        <ul class="anexos" id="desp-anexos-lista"></ul>
        <input id="desp-anexos" name="anexos[]" type="file" multiple accept="{{ $aceitos }}">
        <p class="dica">Nota fiscal, boleto ou contrato. PDF, imagem, XML ou planilha, até 10 MB cada.</p>
        <p class="erro" data-erro="anexos"></p>
      </div>
    </div>
    <footer class="folha-rodape">
      <a class="btn btn-texto" id="desp-detalhes" href="#" hidden>Histórico</a>
      <button type="button" class="btn btn-perigo-txt" data-acao="cancelar-do-form" hidden>Cancelar despesa</button>
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Fechar</button>
      <button type="submit" class="btn btn-pri">Salvar</button>
    </footer>
  </form>
</dialog>

<!-- Registrar pagamento -->
<dialog id="dlg-pagar" class="folha folha-p" aria-labelledby="dlg-pagar-t">
  <form id="form-pagar" novalidate>
    <x-folha-cab id="dlg-pagar" titulo="Registrar pagamento" />
    <div class="folha-corpo">
      <input type="hidden" name="id">
      <p class="folha-nota" id="pagar-nota"></p>
      <div class="grade-2">
        <div class="campo">
          <label for="pagar-data">Pago em</label>
          <input id="pagar-data" name="pagoEm" type="date" required>
          <p class="erro" data-erro="pagoEm"></p>
        </div>
        <x-campo-moeda id="pagar-valor" nome="valor" rotulo="Valor pago" />
      </div>
      <p class="folha-nota">Com juros ou desconto, informe o valor que saiu de fato.</p>
      <div class="campo">
        <label for="pagar-conta">Conta de pagamento <span class="opcional">opcional</span></label>
        <div class="com-mais">
          <select id="pagar-conta" name="contaPagamentoId"></select>
          <button type="button" class="btn btn-sec" data-acao="cadastro-rapido" data-tipo="contas-de-pagamento" data-alvo="pagar-conta" title="Cadastrar conta de pagamento" aria-label="Cadastrar conta de pagamento" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          </button>
        </div>
        <p class="erro" data-erro="contaPagamentoId"></p>
      </div>
      <div class="campo">
        <label for="pagar-comprovante">Comprovante</label>
        <input id="pagar-comprovante" name="comprovante" type="file" accept="{{ $aceitos }}" required>
        <p class="erro" data-erro="comprovante"></p>
      </div>
      <div class="campo">
        <label for="pagar-obs">Observações <span class="opcional">opcional</span></label>
        <textarea id="pagar-obs" name="observacoes" rows="2" maxlength="2000"></textarea>
      </div>
    </div>
    <footer class="folha-rodape">
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
      <button type="submit" class="btn btn-pri">Registrar</button>
    </footer>
  </form>
</dialog>

<!-- Motivo (estornar, cancelar, recusar) -->
<dialog id="dlg-motivo" class="folha folha-p" aria-labelledby="dlg-motivo-t">
  <form id="form-motivo" novalidate>
    <x-folha-cab id="dlg-motivo" titulo="Motivo" />
    <div class="folha-corpo">
      <p id="motivo-txt"></p>
      <div class="campo">
        <label for="motivo-campo">Motivo</label>
        <textarea id="motivo-campo" name="motivo" rows="3" maxlength="1000" required></textarea>
        <p class="erro" data-erro="motivo"></p>
      </div>
    </div>
    <footer class="folha-rodape">
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Voltar</button>
      <button type="submit" class="btn btn-perigo" id="motivo-ok">Confirmar</button>
    </footer>
  </form>
</dialog>

<!-- Cadastro rápido (fornecedor, centro de custo, conta de pagamento) -->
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

<!-- Seletor de mês -->
<dialog id="dlg-mes" class="folha folha-p" aria-labelledby="dlg-mes-t">
  <x-folha-cab id="dlg-mes" titulo="Mês de referência" />
  <div class="folha-corpo">
    <div class="ano-nav">
      <button type="button" class="icone" data-acao="ano-anterior" aria-label="Ano anterior"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
      <strong id="mes-ano">2026</strong>
      <button type="button" class="icone" data-acao="ano-proximo" aria-label="Próximo ano"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
    </div>
    <div class="meses" id="mes-grade"></div>
  </div>
  <footer class="folha-rodape">
    <button type="button" class="btn btn-sec" data-acao="ir-mes-atual">Ir para o mês atual</button>
  </footer>
</dialog>

<!-- Mover as contas selecionadas para outro mês -->
<dialog id="dlg-mover" class="folha folha-p" aria-labelledby="dlg-mover-t">
  <x-folha-cab id="dlg-mover" titulo="Mover para qual mês?" />
  <div class="folha-corpo">
    <p class="folha-nota" id="mover-txt"></p>
    <div class="ano-nav">
      <button type="button" class="icone" data-acao="mover-ano-anterior" aria-label="Ano anterior"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
      <strong id="mover-ano">2026</strong>
      <button type="button" class="icone" data-acao="mover-ano-proximo" aria-label="Próximo ano"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
    </div>
    <div class="meses" id="mover-grade"></div>
  </div>
</dialog>

<!-- Confirmação -->
<dialog id="dlg-confirmar" class="folha folha-p" aria-labelledby="dlg-confirmar-t" aria-describedby="dlg-confirmar-txt">
  <div class="folha-corpo confirmar">
    <h2 id="dlg-confirmar-t"></h2>
    <p id="dlg-confirmar-txt"></p>
  </div>
  <footer class="folha-rodape">
    <span class="espaco"></span>
    <button type="button" class="btn btn-sec" data-resposta="nao">Voltar</button>
    <button type="button" class="btn btn-pri" data-resposta="sim" id="dlg-confirmar-ok">Confirmar</button>
  </footer>
</dialog>
