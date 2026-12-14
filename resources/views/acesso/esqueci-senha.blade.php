@extends('layouts.acesso')

@section('titulo', 'Esqueci a senha · CPO Flow')
@section('cabecalho', 'Esqueci a senha')
@section('subtitulo', 'Informe o seu e-mail e mandamos um link para criar uma senha nova. O código do aplicativo autenticador continua o mesmo.')

@section('formulario')
<form method="POST" action="{{ route('password.email') }}" class="auth-form">
  @csrf
  <x-campo id="email" nome="email" rotulo="E-mail" tipo="email" autocomplete="email" maxlength="255" autofocus />
  <button type="submit" class="btn btn-pri btn-largo">Enviar link</button>
</form>
@endsection

@section('rodape')
<a href="{{ route('login') }}">Voltar para o login</a>
@endsection
