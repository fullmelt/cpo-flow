@extends('layouts.acesso')

@section('titulo', 'Senha nova · CPO Flow')
@section('cabecalho', 'Criar senha nova')

@section('formulario')
<form method="POST" action="{{ route('password.store') }}" class="auth-form">
  @csrf
  <input type="hidden" name="token" value="{{ $token }}">
  <x-campo id="email" nome="email" rotulo="E-mail" tipo="email" :valor="$email" autocomplete="username" maxlength="255" />
  <x-campo id="password" nome="password" rotulo="Senha nova" tipo="password" autocomplete="new-password" maxlength="255" dica="Pelo menos 12 caracteres, com letras e números." autofocus />
  <x-campo id="password_confirmation" nome="password_confirmation" rotulo="Repita a senha nova" tipo="password" autocomplete="new-password" maxlength="255" />
  <button type="submit" class="btn btn-pri btn-largo">Salvar senha</button>
</form>
@endsection

@section('rodape')
<a href="{{ route('login') }}">Voltar para o login</a>
@endsection
