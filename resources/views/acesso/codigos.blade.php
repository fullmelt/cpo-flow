@extends('layouts.acesso')

@section('titulo', 'Códigos de recuperação · CPO Flow')
@section('cabecalho', 'Guarde os códigos de recuperação')
@section('subtitulo', 'Se perder o celular, cada código entra uma vez no lugar do código do aplicativo. Eles aparecem só agora: copie ou baixe e guarde num lugar seguro (um gerenciador de senhas, por exemplo).')
@section('classe-cartao', 'auth-cartao-largo')

@section('formulario')
<ul class="codigos-recuperacao" id="codigos">
  @foreach ($codigos as $codigo)
    <li><code>{{ $codigo }}</code></li>
  @endforeach
</ul>

<div class="auth-linha">
  <button type="button" class="btn btn-sec btn-p" id="copiar-codigos">Copiar</button>
  <a class="btn btn-sec btn-p" download="cpo-flow-codigos-de-recuperacao.txt"
    href="data:text/plain;charset=utf-8,{{ rawurlencode(implode(PHP_EOL, $codigos).PHP_EOL) }}">Baixar</a>
</div>

<a class="btn btn-pri btn-largo" href="{{ route('inicio') }}">Já guardei, continuar</a>
@endsection

@push('scripts')
<script>
  document.getElementById('copiar-codigos').addEventListener('click', function () {
    const texto = Array.from(document.querySelectorAll('#codigos code')).map((c) => c.textContent).join('\n');
    navigator.clipboard.writeText(texto).then(() => { this.textContent = 'Copiado'; });
  });
</script>
@endpush
