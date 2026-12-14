@props(['id', 'titulo'])

<header class="folha-cab">
  <h2 id="{{ $id }}-t">{{ $titulo }}</h2>
  <button type="button" class="icone" data-fechar aria-label="Fechar">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
  </button>
</header>
