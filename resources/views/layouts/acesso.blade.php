@extends('layouts.base')

{{-- Telas de acesso (login, código do 2FA, esqueci a senha): um cartão no meio da página. --}}
@section('classe-body', 'pagina-auth')

@section('conteudo')
<main class="auth">
  <span class="marca auth-marca">
    <x-marca-simbolo />
    <span>CPO <b>Flow</b></span>
  </span>

  <section class="auth-cartao @yield('classe-cartao')">
    <h1>@yield('cabecalho')</h1>
    @hasSection('subtitulo')<p class="auth-sub">@yield('subtitulo')</p>@endif

    @if (session('status'))
      <p class="alerta alerta-ok" role="status">{{ session('status') }}</p>
    @endif

    @yield('formulario')
  </section>

  <div class="auth-rodape">@yield('rodape')</div>
</main>
@endsection
