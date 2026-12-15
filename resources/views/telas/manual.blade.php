@extends('layouts.base')

@section('titulo', ($atual['titulo'] ?? 'Manual').' · Manual · CPO Flow')

@section('conteudo')
<div id="app">
  <x-topo titulo="Manual">
    @if ($pdf)
      <a class="btn btn-sec" href="{{ $pdf }}" target="_blank" rel="noopener">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>
        <span>Baixar PDF</span>
      </a>
    @endif
  </x-topo>

  <main class="pagina pagina-manual" id="conteudo" tabindex="-1">
    <nav class="manual-indice" aria-label="Capítulos do manual">
      <details @if (! $atual) open @endif>
        <summary>Capítulos</summary>
        <ol>
          @foreach ($capitulos as $capitulo)
            <li>
              <a href="{{ route('manual', $capitulo['slug']) }}" @if ($atual && $capitulo['slug'] === $atual['slug']) aria-current="page" @endif>
                {{ $loop->iteration }}. {{ $capitulo['titulo'] }}
              </a>
            </li>
          @endforeach
        </ol>
      </details>
    </nav>

    <div class="manual-corpo">
      <article class="manual-texto">
        {!! $html !!}
      </article>

      <nav class="manual-navegacao" aria-label="Capítulo anterior e seguinte">
        @if ($anterior)
          <a href="{{ route('manual', $anterior['slug']) }}" rel="prev"><span>Anterior</span>{{ $anterior['titulo'] }}</a>
        @else
          <span></span>
        @endif
        @if ($proximo)
          <a href="{{ route('manual', $proximo['slug']) }}" rel="next" class="proximo"><span>Próximo</span>{{ $proximo['titulo'] }}</a>
        @endif
      </nav>
    </div>
  </main>

  @include('telas.partes.comuns', ['atual' => 'manual'])
</div>
@endsection

@push('scripts')
  @foreach (['format', 'api', 'ui', 'tela'] as $js)
    <script src="{{ asset("js/{$js}.js") }}?v={{ filemtime(public_path("js/{$js}.js")) }}"></script>
  @endforeach
  <script>
    CPO.tela.iniciar({ api: null, cadastros: () => null });
    // No computador o índice fica sempre aberto ao lado; no celular, recolhido no alto.
    (function () {
      const indice = document.querySelector('.manual-indice details');
      const largo = window.matchMedia('(min-width: 960px)');
      const ajustar = () => { if (largo.matches) indice.open = true; };
      ajustar();
      largo.addEventListener('change', ajustar);
    })();
  </script>
@endpush
