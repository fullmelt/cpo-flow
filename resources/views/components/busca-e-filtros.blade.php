@props(['rotulo', 'filtros'])

{{-- Busca por texto e chips de filtro (o primeiro começa marcado). $filtros: [chave => rótulo]. --}}
<div class="ferramentas">
  <label class="busca">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
    <span class="sr">{{ $rotulo }}</span>
    <input type="search" id="busca" placeholder="{{ $rotulo }}" autocomplete="off">
  </label>
  <div class="filtros" role="group" aria-label="Mostrar">
    @foreach ($filtros as $chave => $nome)
      <button type="button" class="chip" data-filtro="{{ $chave }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $nome }}<span class="cont" data-cont="{{ $chave }}"></span></button>
    @endforeach
  </div>
</div>
