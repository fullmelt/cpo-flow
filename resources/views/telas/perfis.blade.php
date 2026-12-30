@extends('layouts.base')

@section('titulo', 'Perfis e permissões · CPO Flow')

@section('conteudo')
<div id="app"
  data-api="{{ url('dados') }}/"
  data-login="{{ route('login') }}">
  <x-topo titulo="Perfis e permissões">
    @can('create', \App\Models\Perfil::class)
      <button type="button" class="btn btn-pri btn-add" data-acao="novo">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <span>Perfil</span>
      </button>
    @endcan
  </x-topo>

  <main class="pagina" id="conteudo" tabindex="-1">
    @include('telas.administracao.abas', ['atual' => 'perfis'])

    <section class="bloco" aria-labelledby="aprovacao-t">
      <div class="bloco-cab bloco-cab-quebra">
        <h2 id="aprovacao-t">Aprovação de despesas</h2>
        <button type="button" class="btn btn-sec" data-acao="regras">Configurar</button>
      </div>
      <p class="resumo-regras" id="regras-resumo">Carregando…</p>
    </section>

    <section class="bloco" aria-labelledby="lembretes-t">
      <div class="bloco-cab bloco-cab-quebra">
        <h2 id="lembretes-t">Lembretes de aprovação</h2>
        <button type="button" class="btn btn-sec" data-acao="lembretes">Configurar</button>
      </div>
      <p class="resumo-regras" id="lembretes-resumo">Carregando…</p>
    </section>

    <section class="bloco" aria-labelledby="lista-t">
      <div class="bloco-cab">
        <h2 id="lista-t">Perfis</h2>
      </div>
      <p class="nota-lista">Cada pessoa tem um perfil, e o perfil diz o que ela pode fazer. Ver despesas também dá acesso ao painel e aos cadastros, só para consulta.</p>
      <ul id="lista" class="itens" aria-live="polite"><li class="carregando">Carregando…</li></ul>
    </section>
  </main>

  {{-- Criar e editar perfil. --}}
  <dialog id="dlg-perfil" class="folha" aria-labelledby="dlg-perfil-t">
    <form id="form-perfil" novalidate>
      <x-folha-cab id="dlg-perfil" titulo="Novo perfil" />
      <div class="folha-corpo">
        <div class="grade-2">
          <div class="campo">
            <label for="perfil-nome">Nome</label>
            <input id="perfil-nome" name="nome" type="text" maxlength="60" autocomplete="off" required>
            <p class="dica" id="perfil-nome-dica" hidden>Perfil pronto do sistema: o nome não muda.</p>
            <p class="erro" data-erro="nome"></p>
          </div>
          <div class="campo">
            <label for="perfil-descricao">Descrição <span class="opcional">opcional</span></label>
            <input id="perfil-descricao" name="descricao" type="text" maxlength="255" autocomplete="off">
            <p class="dica">Aparece ao escolher o perfil no cadastro de usuário.</p>
            <p class="erro" data-erro="descricao"></p>
          </div>
        </div>
        <fieldset class="campo">
          <legend>Permissões</legend>
          <div class="escolhas" id="perfil-permissoes"></div>
          <button type="button" class="btn-link" data-acao="marcar-todas">Marcar todas</button>
          <p class="erro" data-erro="permissoes"></p>
        </fieldset>
        <p class="folha-nota" id="perfil-uso" hidden></p>
      </div>
      <footer class="folha-rodape">
        <button type="button" class="btn btn-perigo-txt" data-acao="excluir" hidden>Excluir</button>
        <span class="espaco"></span>
        <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
        <button type="submit" class="btn btn-pri">Salvar</button>
      </footer>
    </form>
  </dialog>

  {{-- Regras de aprovação: quando a despesa precisa de aprovação antes de ser paga. --}}
  <dialog id="dlg-regras" class="folha folha-p" aria-labelledby="dlg-regras-t">
    <form id="form-regras" novalidate>
      <x-folha-cab id="dlg-regras" titulo="Aprovação de despesas" />
      <div class="folha-corpo">
        <p class="folha-nota">Despesas que precisam de aprovação só podem ser pagas depois de aprovadas por quem tem a permissão "Aprovar despesas". Quem lançou a despesa não pode aprová-la.</p>
        <div class="campo">
          <label class="caixa"><input type="checkbox" name="exigir" value="1"> Exigir aprovação antes do pagamento</label>
        </div>
        <div id="regras-detalhes">
          <x-campo-moeda id="regras-valor" nome="aPartirDeCentavos" rotulo="Para despesas a partir de" />
          <p class="dica regras-dica">Use 0,00 para exigir aprovação de todas as despesas.</p>
          <div class="campo">
            <label class="caixa"><input type="checkbox" name="incluirRecorrencias" value="1"> Incluir as despesas geradas por recorrências</label>
            <p class="dica">Desligado, as contas recorrentes (aluguel, assinaturas) seguem sem aprovação a cada mês.</p>
          </div>
          <div id="regras-automatica">
            <div class="campo">
              <label class="caixa"><input type="checkbox" name="aprovarAutomaticamente" value="1"> Aprovar sozinho a recorrência com valor perto do mês anterior</label>
              <p class="dica">Vale quando a conta anterior da mesma recorrência já foi aprovada ou paga e não há nenhum alerta (repetida, boleto que não confere, fornecedor novo). Fica registrado como aprovada pelo sistema.</p>
            </div>
            <div class="grade-2" id="regras-automatica-detalhes">
              <div class="campo">
                <label for="regras-tolerancia">Diferença aceita (%)</label>
                <input id="regras-tolerancia" name="toleranciaPercentual" type="number" inputmode="numeric" min="0" max="{{ \App\Aprovacao\RegrasDeAprovacao::TOLERANCIA_MAXIMA }}" step="1">
                <p class="dica">Para mais ou para menos. 0 exige o mesmo valor.</p>
                <p class="erro" data-erro="toleranciaPercentual"></p>
              </div>
              <x-campo-moeda id="regras-teto" nome="tetoAutomaticoCentavos" rotulo="Até o valor de" />
            </div>
          </div>
        </div>
      </div>
      <footer class="folha-rodape">
        <span class="espaco"></span>
        <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
        <button type="submit" class="btn btn-pri">Salvar</button>
      </footer>
    </form>
  </dialog>

  <dialog id="dlg-lembretes" class="folha folha-p" aria-labelledby="dlg-lembretes-t">
    <form id="form-lembretes" novalidate>
      <x-folha-cab id="dlg-lembretes" titulo="Lembretes de aprovação" />
      <div class="folha-corpo">
        <p class="folha-nota">Valem quando a aprovação de despesas está ligada. Cada pessoa recebe no máximo um lembrete por dia, nos dias úteis, entre 8h e 18h.</p>
        <div class="campo">
          <label for="lembretes-horas">Lembrar quem aprova depois de</label>
          <select id="lembretes-horas" name="lembrarDepoisDeHoras">
            @foreach (\App\Aprovacao\Lembretes::HORAS as $horas)
              <option value="{{ $horas }}">{{ $horas === 0 ? 'Não lembrar' : $horas.' horas esperando' }}</option>
            @endforeach
          </select>
          <p class="dica">Quem tem a permissão "Aprovar despesas" recebe por e-mail a lista do que espera por ela.</p>
          <p class="erro" data-erro="lembrarDepoisDeHoras"></p>
        </div>
        <div class="campo">
          <label for="lembretes-escalar">Avisar os administradores depois de</label>
          <select id="lembretes-escalar" name="avisarAdministradoresDepoisDeHoras">
            @foreach (\App\Aprovacao\Lembretes::HORAS_ESCALAR as $horas)
              <option value="{{ $horas }}">{{ $horas === 0 ? 'Não avisar' : $horas.' horas parada' }}</option>
            @endforeach
          </select>
          <p class="dica">Cada despesa parada vai uma vez só para quem administra o sistema.</p>
          <p class="erro" data-erro="avisarAdministradoresDepoisDeHoras"></p>
        </div>
        <div id="lembretes-email">
          <div class="campo">
            <label class="caixa"><input type="checkbox" name="aprovarPeloEmail" value="1"> Permitir aprovar ou recusar pelo link do lembrete, sem entrar</label>
            <p class="dica">Só para despesa sem alerta "Conferir" e até o valor abaixo. O link vale {{ \App\Aprovacao\Lembretes::HORAS_DO_LINK }} horas, é de uma pessoa só e deixa de valer se a despesa mudar. Abrir o link não decide nada: a pessoa confirma na página. Fica registrado no nome dela, "pelo link do e-mail". Como não pede o código do 2FA, use um valor baixo.</p>
          </div>
          <div id="lembretes-teto-campo">
            <x-campo-moeda id="lembretes-teto" nome="tetoDoEmailCentavos" rotulo="Até o valor de" />
          </div>
        </div>
      </div>
      <footer class="folha-rodape">
        <span class="espaco"></span>
        <button type="button" class="btn btn-sec" data-fechar>Cancelar</button>
        <button type="submit" class="btn btn-pri">Salvar</button>
      </footer>
    </form>
  </dialog>

  @include('telas.partes.comuns', ['atual' => 'perfis'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela', 'perfis'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
@endpush
