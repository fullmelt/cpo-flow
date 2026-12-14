@extends('layouts.acesso')

@section('titulo', 'Verificação em duas etapas · CPO Flow')
@section('cabecalho', 'Verificação em duas etapas')
@section('subtitulo')
  @if ($recuperacao)
    Digite um dos códigos de recuperação que você guardou ao configurar o aplicativo. Cada um vale uma vez só.
  @else
    Abra o aplicativo autenticador (Google Authenticator, Microsoft Authenticator…) e digite o código de 6 dígitos do CPO Flow.
  @endif
@endsection

@section('formulario')
<form method="POST" action="{{ route('login.codigo') }}" class="auth-form">
  @csrf
  @if ($recuperacao)
    <input type="hidden" name="recuperacao" value="1">
    <x-campo id="codigo" nome="codigo" rotulo="Código de recuperação" autocomplete="one-time-code" maxlength="64" autocapitalize="off" spellcheck="false" autofocus />
  @else
    <x-campo id="codigo" nome="codigo" rotulo="Código" autocomplete="one-time-code" inputmode="numeric" maxlength="7" pattern="[0-9 ]*" class="codigo-2fa" autofocus />
  @endif

  <button type="submit" class="btn btn-pri btn-largo">Confirmar</button>
</form>

@if ($recuperacao)
  <a href="{{ route('login.codigo') }}">Usar o código do aplicativo</a>
@else
  <a href="{{ route('login.codigo', ['recuperacao' => 1]) }}">Perdi o celular: usar um código de recuperação</a>
@endif
@endsection

@section('rodape')
<a href="{{ route('login') }}">Voltar para o login</a>
@endsection
