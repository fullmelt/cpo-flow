@include('telas.partes.despesa-janelas')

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

