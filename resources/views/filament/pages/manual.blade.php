<x-filament-panels::page>
    <style>
        .cpo-manual { display: grid; gap: 1.5rem; }
        @media (min-width: 1024px) { .cpo-manual { grid-template-columns: 15rem minmax(0, 1fr); align-items: start; } }
        .cpo-manual-indice { position: sticky; top: 5rem; }
        .cpo-manual-indice ol { list-style: none; margin: 0; padding: 0; display: grid; gap: .125rem; }
        .cpo-manual-indice a { display: block; padding: .375rem .625rem; border-radius: .5rem; font-size: .875rem; color: var(--gray-600); }
        .cpo-manual-indice a:hover { background: var(--gray-100); color: var(--gray-950); }
        .cpo-manual-indice a[aria-current="page"] { background: var(--primary-50); color: var(--primary-700); font-weight: 600; }
        .dark .cpo-manual-indice a { color: var(--gray-400); }
        .dark .cpo-manual-indice a:hover { background: rgb(255 255 255 / .05); color: #fff; }
        .dark .cpo-manual-indice a[aria-current="page"] { background: rgb(255 255 255 / .05); color: var(--primary-400); }
        .cpo-manual-texto { max-width: 52rem; }
        .cpo-manual-texto img { max-width: 100%; height: auto; border: 1px solid var(--gray-200); border-radius: .75rem; box-shadow: 0 1px 3px rgb(0 0 0 / .08); }
        .dark .cpo-manual-texto img { border-color: rgb(255 255 255 / .1); }
        .cpo-manual-texto blockquote { border-inline-start: 4px solid var(--primary-500); background: var(--primary-50); padding: .75rem 1rem; border-radius: .5rem; font-style: normal; }
        .dark .cpo-manual-texto blockquote { background: rgb(255 255 255 / .04); }
        .cpo-manual-texto blockquote p::before, .cpo-manual-texto blockquote p::after { content: none; }
        .cpo-manual-navegacao { display: flex; justify-content: space-between; gap: 1rem; margin-top: 2rem; font-size: .875rem; }
    </style>

    @php
        $lista = $capitulos->values();
        $posicao = $atual ? $lista->search(fn ($c) => $c['slug'] === $atual['slug']) : false;
        $anterior = $posicao !== false && $posicao > 0 ? $lista[$posicao - 1] : null;
        $proximo = $posicao !== false ? ($lista[$posicao + 1] ?? null) : null;
        $link = fn (array $c) => \App\Filament\Pages\Manual::getUrl(['capitulo' => $c['slug']]);
    @endphp

    <div class="cpo-manual">
        <nav class="cpo-manual-indice" aria-label="Capítulos do manual">
            <x-filament::section compact>
                <ol>
                    @foreach ($capitulos as $capitulo)
                        <li>
                            <a href="{{ $link($capitulo) }}" @if ($atual && $capitulo['slug'] === $atual['slug']) aria-current="page" @endif>
                                {{ $loop->iteration }}. {{ $capitulo['titulo'] }}
                            </a>
                        </li>
                    @endforeach
                </ol>
            </x-filament::section>
        </nav>

        <x-filament::section>
            <article class="fi-prose cpo-manual-texto">
                {!! $html !!}
            </article>

            <nav class="cpo-manual-navegacao" aria-label="Capítulo anterior e seguinte">
                <span>
                    @if ($anterior)
                        <x-filament::link :href="$link($anterior)" icon="heroicon-m-arrow-left">{{ $anterior['titulo'] }}</x-filament::link>
                    @endif
                </span>
                <span>
                    @if ($proximo)
                        <x-filament::link :href="$link($proximo)" icon="heroicon-m-arrow-right" icon-position="after">{{ $proximo['titulo'] }}</x-filament::link>
                    @endif
                </span>
            </nav>
        </x-filament::section>
    </div>
</x-filament-panels::page>
