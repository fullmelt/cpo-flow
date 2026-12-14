@props(['id', 'nome', 'rotulo', 'obrigatorio' => true])

{{-- Campo em reais com prefixo R$: a pessoa digita "1.234,56" e o JavaScript manda centavos. --}}
<div class="campo">
  <label for="{{ $id }}">{{ $rotulo }}@unless ($obrigatorio) <span class="opcional">opcional</span>@endunless</label>
  <div class="entrada-moeda">
    <span aria-hidden="true">R$</span>
    <input id="{{ $id }}" name="{{ $nome }}" type="text" inputmode="decimal" autocomplete="off" placeholder="0,00" data-moeda @if ($obrigatorio) required @endif>
  </div>
  <p class="erro" data-erro="{{ $nome }}"></p>
</div>
