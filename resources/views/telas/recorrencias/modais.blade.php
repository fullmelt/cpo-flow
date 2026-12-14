{{-- Nova recorrência e edição. Os dados da despesa vão para cada despesa gerada. --}}
<dialog id="dlg-recorrencia" class="folha" aria-labelledby="dlg-recorrencia-t">
  <form id="form-recorrencia" novalidate>
    <x-folha-cab id="dlg-recorrencia" titulo="Nova recorrência" />
    <div class="folha-corpo">
      <div class="campo">
        <label for="rec-descricao">Descrição</label>
        <input id="rec-descricao" name="descricao" type="text" maxlength="200" autocomplete="off" required placeholder="Ex.: Aluguel da sede, CloudTalk">
        <p class="dica">Cada despesa recebe o mês no fim: "Aluguel da sede (12/2026)".</p>
        <p class="erro" data-erro="descricao"></p>
      </div>

      <div class="campo">
        <label for="rec-fornecedor">Fornecedor <span class="opcional">opcional</span></label>
        <div class="com-mais">
          <select id="rec-fornecedor" name="fornecedorId"></select>
          <button type="button" class="btn btn-sec" data-acao="cadastro-rapido" data-tipo="fornecedores" data-alvo="rec-fornecedor" title="Cadastrar fornecedor" aria-label="Cadastrar fornecedor" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          </button>
        </div>
        <p class="erro" data-erro="fornecedorId"></p>
      </div>

      <div class="campo">
        <label for="rec-categoria">Categoria</label>
        <select id="rec-categoria" name="categoriaId" required></select>
        <p class="dica-sugestao" id="rec-sugestao" hidden></p>
        <p class="erro" data-erro="categoriaId"></p>
      </div>

      <div class="campo">
        <label for="rec-centro">Centro de custo <span class="opcional">opcional</span></label>
        <div class="com-mais">
          <select id="rec-centro" name="centroCustoId"></select>
          <button type="button" class="btn btn-sec" data-acao="cadastro-rapido" data-tipo="centros-de-custo" data-alvo="rec-centro" title="Cadastrar centro de custo" aria-label="Cadastrar centro de custo" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
          </button>
        </div>
        <p class="erro" data-erro="centroCustoId"></p>
      </div>

      <fieldset class="campo">
        <legend>O valor é</legend>
        <div class="segmentado" id="rec-tipos"></div>
        <p class="dica" id="rec-tipo-dica"></p>
        <p class="erro" data-erro="tipoValor"></p>
      </fieldset>

      <div data-tipo-valor="fixo">
        <x-campo-moeda id="rec-valor" nome="valor" rotulo="Valor mensal" />
      </div>

      <div class="campo" data-tipo-valor="integracao" hidden>
        <label for="rec-integracao">Integração</label>
        <select id="rec-integracao" name="integracao"></select>
        <p class="erro" data-erro="integracao"></p>
      </div>

      <div class="grade-2">
        <div class="campo">
          <label for="rec-dia">Dia do vencimento</label>
          <input id="rec-dia" name="diaVencimento" type="number" min="1" max="31" inputmode="numeric" required>
          <p class="dica">Em meses mais curtos, vira o último dia.</p>
          <p class="erro" data-erro="diaVencimento"></p>
        </div>
        <div class="campo">
          <label for="rec-vence">Vence</label>
          <select id="rec-vence" name="mesesAposCompetencia">
            <option value="0">No próprio mês</option>
            <option value="1">No mês seguinte</option>
          </select>
          <p class="dica">Conta de consumo (ex.: CloudTalk de novembro) costuma vencer no mês seguinte.</p>
          <p class="erro" data-erro="mesesAposCompetencia"></p>
        </div>
        <div class="campo">
          <label for="rec-inicio">Primeiro mês</label>
          <input id="rec-inicio" name="inicio" type="month" required>
          <p class="erro" data-erro="inicio"></p>
        </div>
        <div class="campo">
          <label for="rec-fim">Último mês <span class="opcional">opcional</span></label>
          <input id="rec-fim" name="fim" type="month">
          <p class="dica">Em branco: sem fim.</p>
          <p class="erro" data-erro="fim"></p>
        </div>
      </div>

      <div class="campo">
        <label for="rec-obs">Observações <span class="opcional">opcional</span></label>
        <textarea id="rec-obs" name="observacoes" rows="2" maxlength="5000"></textarea>
        <p class="erro" data-erro="observacoes"></p>
      </div>

      <div class="campo">
        <label class="caixa"><input type="checkbox" name="ativa" value="1" checked> Ativa</label>
        <p class="dica">Inativa não gera novas despesas; as já geradas continuam.</p>
      </div>
      <p class="folha-nota" id="rec-geradas" hidden></p>
    </div>
    <footer class="folha-rodape">
      <span class="espaco"></span>
      <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
      <button type="submit" class="btn btn-pri">Salvar</button>
    </footer>
  </form>
</dialog>
