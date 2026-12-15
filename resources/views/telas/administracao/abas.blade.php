{{-- Usuários e Perfis: duas telas da mesma seção, com abas entre elas. --}}
<nav class="abas" aria-label="Administração de acesso">
  @can('viewAny', \App\Models\User::class)
    <a href="{{ route('usuarios') }}" @if ($atual === 'usuarios') aria-current="page" @endif>Usuários</a>
  @endcan
  @can('viewAny', \App\Models\Perfil::class)
    <a href="{{ route('perfis') }}" @if ($atual === 'perfis') aria-current="page" @endif>Perfis e permissões</a>
  @endcan
</nav>
