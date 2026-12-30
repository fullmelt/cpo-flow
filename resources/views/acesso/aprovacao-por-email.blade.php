@extends('layouts.acesso')

@section('titulo', 'Aprovação de despesa · CPO Flow')
@section('classe-cartao', 'cartao-aprovacao')
@section('cabecalho', match (true) {
    $feito === 'aprovada' => 'Despesa aprovada',
    $feito === 'recusada' => 'Despesa recusada',
    $problema !== null => 'Não dá para decidir por aqui',
    default => 'Aprovar despesa',
})

@section('formulario')
@if ($despesa)
  <dl class="resumo-email">
    <dt>Despesa</dt><dd><strong>{{ $despesa->descricao }}</strong></dd>
    <dt>Valor</dt><dd class="num">{{ $despesa->valor_centavos !== null ? \App\Support\Dinheiro::formatar($despesa->valor_centavos) : 'sem valor' }}</dd>
    <dt>Vencimento</dt><dd>{{ $despesa->vencimento->format('d/m/Y') }}</dd>
    @if ($despesa->fornecedor)<dt>Fornecedor</dt><dd>{{ $despesa->fornecedor->nome }}</dd>@endif
    @if ($despesa->categoria)<dt>Categoria</dt><dd>{{ $despesa->categoria->nome }}</dd>@endif
    @if ($despesa->centroCusto)<dt>Centro de custo</dt><dd>{{ $despesa->centroCusto->rotulo() }}</dd>@endif
    @if ($despesa->numero_documento)<dt>Nº do documento</dt><dd>{{ $despesa->numero_documento }}</dd>@endif
    <dt>Lançada por</dt><dd>{{ $despesa->criador?->name ?? 'Sistema' }}</dd>
    @if ($despesa->observacoes)<dt>Observações</dt><dd class="pre">{{ $despesa->observacoes }}</dd>@endif
  </dl>
@endif

@if ($feito)
  <p class="alerta alerta-ok" role="status">
    {{ $feito === 'aprovada' ? 'Pronto: a despesa foi aprovada e já pode ser paga.' : 'Pronto: a despesa foi recusada. Quem lançou vai ver o motivo.' }}
    Fica registrado no seu nome, pelo link do e-mail.
  </p>
@elseif ($problema)
  <p class="alerta alerta-erro" role="alert">{{ $problema }}</p>
  <p>Entre no CPO Flow para ver a despesa e decidir por lá.</p>
  <a class="btn btn-pri btn-largo" href="{{ route('aprovacoes') }}">Abrir a fila de aprovações</a>
@else
  @if ($alertas)
    <ul class="alertas">
      @foreach ($alertas as $alerta)
        <li class="alerta-{{ $alerta->nivel }}"><strong>{{ $alerta->nivel === \App\Aprovacao\Alerta::ALTO ? 'Conferir' : 'Atenção' }}:</strong> {{ $alerta->texto }}</li>
      @endforeach
    </ul>
  @endif
  <p class="dica">{{ $usuario->name }}, confira os dados acima. Anexos e o histórico estão na página da despesa, no CPO Flow.</p>

  <form method="POST" action="{{ $acao }}" class="auth-form">
    @csrf
    <input type="hidden" name="decisao" value="aprovar">
    <button type="submit" class="btn btn-pri btn-largo">Aprovar</button>
  </form>

  <details class="recusar-email" @if ($errors->has('motivo')) open @endif>
    <summary>Recusar</summary>
    <form method="POST" action="{{ $acao }}" class="auth-form">
      @csrf
      <input type="hidden" name="decisao" value="recusar">
      <div class="campo">
        <label for="motivo">Motivo da recusa</label>
        <textarea id="motivo" name="motivo" rows="3" maxlength="1000" required
          @error('motivo') aria-invalid="true" aria-describedby="motivo-erro" @enderror>{{ old('motivo') }}</textarea>
        <p class="dica">Quem lançou vai ler isto para corrigir.</p>
        @error('motivo')<p class="erro" id="motivo-erro">{{ $message }}</p>@enderror
      </div>
      <button type="submit" class="btn btn-sec btn-largo">Recusar</button>
    </form>
  </details>
@endif
@endsection

@section('rodape')
@if ($despesa && ($feito || ! $problema))
  <a href="{{ route('despesas.detalhe', $despesa->id) }}">Ver a despesa no CPO Flow</a> (pede login)
@endif
@endsection
