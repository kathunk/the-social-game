@props(['name', 'pills', 'onOrange' => false])

{{-- One game on the landing page: a hovering phone beside the pitch. Sides and backgrounds alternate down the page. --}}
<section class="relative py-16 lg:py-24 {{ $onOrange ? 'bg-bold-orange text-pale' : 'bg-pale text-zinc-900' }}" data-landing-game="{{ $name }}">
    <div class="max-w-5xl mx-auto px-6 grid md:grid-cols-2 gap-12 items-center">
        <div @class(['md:order-2' => ! $onOrange])>
            <div class="phone-frame animate-float-slow">
                {{ $phone }}
            </div>
        </div>

        <div>
            <h2 class="text-3xl md:text-4xl font-bold mb-4 leading-tight">{{ $name }}</h2>
            <div class="space-y-4 text-base md:text-lg opacity-90 leading-relaxed">
                {{ $slot }}
            </div>
            <div class="mt-6 flex gap-2 flex-wrap">
                @foreach ($pills as $pill)
                    <span class="text-xs font-semibold rounded-full px-3 py-1 {{ $onOrange ? 'bg-white/15' : 'bg-white' }}">{{ $pill }}</span>
                @endforeach
            </div>
        </div>
    </div>
</section>
