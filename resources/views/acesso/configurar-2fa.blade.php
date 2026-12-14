@extends('layouts.acesso')

@section('titulo', 'Configurar a verificação em duas etapas · CPO Flow')
@section('cabecalho', 'Configure a verificação em duas etapas')
@section('subtitulo', 'Obrigatória para todos: além da senha, o login pede um código do aplicativo autenticador do seu celular.')
@section('classe-cartao', 'auth-cartao-largo')

@section('formulario')
<ol class="passos-2fa">
  <li>Instale um aplicativo autenticador no celular, se ainda não tiver: Google Authenticator, Microsoft Authenticator ou outro.</li>
  <li>
    No aplicativo, escolha adicionar conta e leia este QR code:
    <img class="qr-2fa" src="{{ $qrCode }}" alt="QR code para adicionar o CPO Flow ao aplicativo autenticador" width="192" height="192">
    <span class="dica">Não dá para ler? Digite esta chave no aplicativo: <code class="segredo-2fa">{{ trim(chunk_split($segredo, 4, ' ')) }}</code></span>
  </li>
  <li>Digite o código de 6 dígitos que o aplicativo mostra e a sua senha para confirmar.</li>
</ol>

<form method="POST" action="{{ route('dois-fatores') }}" class="auth-form">
  @csrf
  <x-campo id="codigo" nome="codigo" rotulo="Código do aplicativo" autocomplete="one-time-code" inputmode="numeric" maxlength="7" pattern="[0-9 ]*" class="codigo-2fa" autofocus />
  <x-campo id="password" nome="password" rotulo="Sua senha" tipo="password" autocomplete="current-password" maxlength="255" />
  <button type="submit" class="btn btn-pri btn-largo">Ativar</button>
</form>
@endsection

@section('rodape')
<form method="POST" action="{{ route('sair') }}">
  @csrf
  <button type="submit" class="btn-link">Sair</button>
</form>
@endsection
