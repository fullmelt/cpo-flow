@props(['id', 'nome', 'rotulo', 'tipo' => 'text', 'valor' => null, 'autocomplete' => null, 'obrigatorio' => true, 'dica' => null, 'bolsa' => 'default'])

{{-- Campo de formulário enviado ao servidor, com rótulo, dica e o erro de validação ("bolsa" = error bag). --}}
<div class="campo">
  <label for="{{ $id }}">{{ $rotulo }}</label>
  <input id="{{ $id }}" name="{{ $nome }}" type="{{ $tipo }}"
    @if ($tipo !== 'password') value="{{ old($nome, $valor) }}" @endif
    @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
    @if ($obrigatorio) required @endif
    @error($nome, $bolsa) aria-invalid="true" aria-describedby="{{ $id }}-erro" @enderror
    {{ $attributes }}>
  @if ($dica)<p class="dica">{{ $dica }}</p>@endif
  @error($nome, $bolsa)<p class="erro" id="{{ $id }}-erro">{{ $message }}</p>@enderror
</div>
