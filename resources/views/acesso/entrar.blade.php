@extends('layouts.acesso')

@section('titulo', 'Entrar · CPO Flow')
@section('cabecalho', 'Entrar')
@section('subtitulo', 'Controle de despesas da Unicpo.')

@section('formulario')
<form method="POST" action="{{ route('login') }}" class="auth-form">
  @csrf
  <x-campo id="email" nome="email" rotulo="E-mail" tipo="email" autocomplete="username" maxlength="255" autofocus />
  <x-campo id="password" nome="password" rotulo="Senha" tipo="password" autocomplete="current-password" maxlength="255" />

  <div class="auth-linha">
    <label class="caixa"><input type="checkbox" name="lembrar" id="lembrar" value="1" @checked(old('lembrar'))> Manter conectado</label>
    <a href="{{ route('password.request') }}">Esqueci a senha</a>
  </div>

  <button type="submit" class="btn btn-pri btn-largo">Entrar</button>
</form>
@endsection

@section('rodape')
Ainda não tem acesso? Peça a um administrador do CPO Flow.
@endsection
