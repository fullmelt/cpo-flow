{{-- Menu das seções (folha). As seções vêm de App\Telas\Menu, já filtradas pelo perfil. --}}
@php($painel = \Filament\Facades\Filament::getPanel('app'))
<dialog id="dlg-menu" class="folha" aria-labelledby="dlg-menu-t">
  <x-folha-cab id="dlg-menu" titulo="Menu" />
  <div class="folha-corpo">
    <nav class="menu-secoes" aria-label="Seções do sistema">
      @foreach (\App\Telas\Menu::secoes($atual ?? '') as $secao => $itens)
        <div>
          <h3>{{ $secao }}</h3>
          <ul>
            @foreach ($itens as $item)
              <li><a href="{{ $item['url'] }}" @class(['antiga' => $item['antiga']]) @if ($item['atual']) aria-current="page" @endif>{{ $item['rotulo'] }}</a></li>
            @endforeach
          </ul>
        </div>
      @endforeach
    </nav>
    <div class="menu-usuario">
      <p>{{ auth()->user()->name }} · {{ auth()->user()->email }}</p>
      @if ($painel->hasProfile())
        <div class="menu-secoes"><ul><li><a href="{{ $painel->getProfileUrl() }}" class="antiga">Minha conta</a></li></ul></div>
      @endif
      <form method="post" action="{{ $painel->getLogoutUrl() }}" class="menu-secoes">
        @csrf
        <ul><li><button type="submit">Sair</button></li></ul>
      </form>
    </div>
  </div>
</dialog>
