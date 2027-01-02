@props(['name', 'slug', 'pills', 'look' => null, 'onOrange' => false, 'phoneFirst' => false])

@php
    $background = $onOrange ? 'bg-bold-orange text-pale' : 'bg-pale text-zinc-900';
@endphp

{{--
    One game on the landing page: a hovering phone beside the pitch. Sides alternate down the page. A game with a look
    of its own wears it here too, name first on a phone. The backgrounds of the others alternate.
--}}
<section
    class="relative py-16 lg:py-24 {{ $look ? 'game-surface' : $background }}"
    data-landing-game="{{ $name }}"
    @if ($look) data-game-theme="{{ $look }}" @endif
>
    @if ($look)
        <x-game-themes.backdrop :look="$look" />
    @endif

    <div class="max-w-5xl mx-auto px-6 grid md:grid-cols-2 gap-12 items-center">
        <div @class(['min-w-0', 'md:order-2' => ! $phoneFirst, 'max-md:order-2' => $look])>
            <div class="phone-frame animate-float-slow">
                {{ $phone }}
            </div>
        </div>

        <div class="min-w-0">
            @if ($look)
                <x-game-themes.masthead :look="$look" :name="$name" tag="h2" />
            @else
                <h2 class="text-3xl md:text-4xl font-bold mb-4 leading-tight">{{ $name }}</h2>
            @endif

            <div @if ($look) data-card class="p-6" @endif>
                <div class="space-y-4 text-base md:text-lg leading-relaxed {{ $look ? '' : 'opacity-90' }}">
                    {{ $slot }}
                </div>
                <div class="mt-6 flex gap-2 flex-wrap">
                    @foreach ($pills as $pill)
                        <span class="text-xs font-semibold rounded-full px-3 py-1 {{ $look ? 'game-pill' : ($onOrange ? 'bg-white/15' : 'bg-white') }}">{{ $pill }}</span>
                    @endforeach
                </div>
                @if (App\Support\GameModeCardRegistry::modeToPlay($slug))
                    <a href="{{ route('play', $slug) }}" rel="nofollow"
                       class="mt-6 inline-block font-bold py-3 px-6 rounded-xl hover:scale-105 transition-transform {{ $look ? 'game-button' : ($onOrange ? 'bg-white text-bold-orange' : 'bg-bold-orange text-white') }}">
                        Play now
                    </a>
                @endif
            </div>
        </div>
    </div>
</section>
