{{-- Menu das seções (folha). As seções vêm de App\Telas\Menu, já filtradas pelo perfil. --}}
<dialog id="dlg-menu" class="folha" aria-labelledby="dlg-menu-t">
  <x-folha-cab id="dlg-menu" titulo="Menu" />
  <div class="folha-corpo">
    <nav class="menu-secoes" aria-label="Seções do sistema">
      @foreach (\App\Telas\Menu::secoes($atual ?? '') as $secao => $itens)
        <div>
          <h3>{{ $secao }}</h3>
          <ul>
            @foreach ($itens as $item)
              <li><a href="{{ $item['url'] }}" @if ($item['atual']) aria-current="page" @endif>{{ $item['rotulo'] }}@isset($item['contagem'])<span class="cont" title="{{ $item['contagem'] }} esperando a sua aprovação"><span class="sr">, esperando: </span>{{ $item['contagem'] }}</span>@endisset</a></li>
            @endforeach
          </ul>
        </div>
      @endforeach
    </nav>
    <div class="menu-usuario">
      <p>{{ auth()->user()->name }} · {{ auth()->user()->email }}</p>
      <div class="menu-secoes"><ul><li><a href="{{ route('conta') }}" @if (($atual ?? '') === 'conta') aria-current="page" @endif>Minha conta</a></li></ul></div>
      <form method="post" action="{{ route('sair') }}" class="menu-secoes">
        @csrf
        <ul><li><button type="submit">Sair</button></li></ul>
      </form>
    </div>
  </div>
</dialog>
