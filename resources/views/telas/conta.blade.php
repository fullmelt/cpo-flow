@extends('layouts.base')

@section('titulo', 'Minha conta · CPO Flow')

@section('conteudo')
<div id="app">
  <x-topo titulo="Minha conta" />

  <main class="pagina pagina-estreita pagina-conta" id="conteudo" tabindex="-1">
    <div class="conta-titulo">
      <p class="rotulo">Minha conta</p>
      <h1>{{ $usuario->name }}</h1>
      <p class="conta-meta">Perfil {{ $perfil ?? 'sem perfil' }} · quem muda o perfil é um administrador, em Usuários.</p>
    </div>

    @if (session('status'))
      <p class="alerta alerta-ok" role="status">{{ session('status') }}</p>
    @endif

    <section class="cartao" aria-labelledby="dados-t">
      <h2 id="dados-t">Seus dados</h2>
      <form method="POST" action="{{ route('conta.dados') }}" class="auth-form">
        @csrf
        <x-campo id="conta-nome" nome="name" rotulo="Nome" :valor="$usuario->name" bolsa="dados" maxlength="255" autocomplete="name" />
        <x-campo id="conta-email" nome="email" rotulo="E-mail" tipo="email" :valor="$usuario->email" bolsa="dados" maxlength="255" autocomplete="email" dica="É o e-mail do login e o que recebe o link de esqueci a senha." />
        <x-campo id="conta-senha-dados" nome="senha_atual" rotulo="Senha atual (só para trocar o e-mail)" tipo="password" bolsa="dados" :obrigatorio="false" autocomplete="current-password" maxlength="255" />
        <div><button type="submit" class="btn btn-pri">Salvar</button></div>
      </form>
    </section>

    @if ($podeTerAviso)
      @php($diasAtual = old('aviso_vencimento_dias', $usuario->aviso_vencimento_dias ?? null))
      <section class="cartao" aria-labelledby="avisos-t">
        <h2 id="avisos-t">Aviso de vencimento</h2>
        <p class="cartao-sub">Um e-mail nos dias úteis de manhã com as contas atrasadas e as que vencem nos próximos dias. Só chega quando há alguma, e no máximo um por dia.</p>
        <form method="POST" action="{{ route('conta.avisos') }}" class="form-linha">
          @csrf
          <div class="campo">
            <label for="aviso-dias">Receber o aviso</label>
            <select id="aviso-dias" name="aviso_vencimento_dias" @error('aviso_vencimento_dias', 'avisos') aria-invalid="true" aria-describedby="aviso-dias-erro" @enderror>
              <option value="" @selected($diasAtual === null || $diasAtual === '')>Não receber</option>
              @foreach ($diasDeAviso as $dias)
                <option value="{{ $dias }}" @selected((string) $diasAtual === (string) $dias)>{{ $dias === 1 ? 'Com 1 dia de antecedência' : "Com {$dias} dias de antecedência" }}</option>
              @endforeach
            </select>
            <p class="dica">Vai para {{ $usuario->email }}.</p>
            @error('aviso_vencimento_dias', 'avisos')<p class="erro" id="aviso-dias-erro">{{ $message }}</p>@enderror
          </div>
          <button type="submit" class="btn btn-sec">Salvar aviso</button>
        </form>
      </section>
    @endif

    <section class="cartao" aria-labelledby="senha-t">
      <h2 id="senha-t">Senha</h2>
      <p class="cartao-sub">Ao trocar, os outros aparelhos em que você está conectado pedem login de novo.</p>
      <form method="POST" action="{{ route('conta.senha') }}" class="auth-form">
        @csrf
        <x-campo id="senha-atual" nome="senha_atual" rotulo="Senha atual" tipo="password" bolsa="senha" autocomplete="current-password" maxlength="255" />
        <x-campo id="senha-nova" nome="password" rotulo="Senha nova" tipo="password" bolsa="senha" autocomplete="new-password" maxlength="255" dica="Pelo menos 12 caracteres, com letras e números." />
        <x-campo id="senha-repetir" nome="password_confirmation" rotulo="Repita a senha nova" tipo="password" bolsa="senha" autocomplete="new-password" maxlength="255" />
        <div><button type="submit" class="btn btn-pri">Trocar senha</button></div>
      </form>
    </section>

    <section class="cartao" aria-labelledby="dois-fatores-t">
      <h2 id="dois-fatores-t">Verificação em duas etapas</h2>
      <p class="cartao-sub">
        <span class="selo selo-pago">Ativa</span>
        O login pede o código do aplicativo autenticador.
        @if ($codigosRestantes === 0)
          <strong>Você não tem mais códigos de recuperação:</strong> gere novos.
        @else
          {{ $codigosRestantes }} {{ $codigosRestantes === 1 ? 'código de recuperação restante' : 'códigos de recuperação restantes' }}.
        @endif
      </p>

      <h3>Códigos de recuperação</h3>
      <p class="dica">Servem para entrar se você perder o celular. Gerar novos invalida os antigos.</p>
      <form method="POST" action="{{ route('conta.codigos') }}" class="form-linha">
        @csrf
        <x-campo id="codigos-senha" nome="senha_atual" rotulo="Senha atual" tipo="password" bolsa="codigos" autocomplete="current-password" maxlength="255" />
        <button type="submit" class="btn btn-sec">Gerar novos códigos</button>
      </form>

      <h3>Trocar de aplicativo ou de celular</h3>
      <p class="dica">Confirme com a senha e o código do aplicativo atual (ou, se perdeu o celular, um código de recuperação); em seguida você lê um QR code novo. Perdeu o celular e os códigos? Peça a um administrador para redefinir o seu 2FA.</p>
      <form method="POST" action="{{ route('conta.aplicativo') }}" class="form-linha">
        @csrf
        <x-campo id="app-senha" nome="senha_atual" rotulo="Senha atual" tipo="password" bolsa="aplicativo" autocomplete="current-password" maxlength="255" />
        <x-campo id="app-codigo" nome="codigo" rotulo="Código atual" bolsa="aplicativo" autocomplete="one-time-code" maxlength="64" />
        <button type="submit" class="btn btn-sec">Trocar aplicativo</button>
      </form>
    </section>

    <form method="POST" action="{{ route('sair') }}">
      @csrf
      <button type="submit" class="btn btn-sec btn-largo">Sair</button>
    </form>
  </main>

  @include('telas.partes.comuns', ['atual' => 'conta'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
  <script>CPO.tela.iniciar({ api: null, cadastros: () => null });</script>
@endpush
