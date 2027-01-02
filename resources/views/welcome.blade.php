<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <x-meta-tags
        title="The Social Game™: Brainy social games for groups of any size"
        description="Like Jackbox, but smarter, free, and web-based. Play smart social games with your friends, your party, or your whole conference."
        url="{{ request()->url() }}"
    />

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=fredoka:400,500,600" rel="stylesheet" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka+One&display=swap" rel="stylesheet">
    <link href="https://fonts.bunny.net/css?family=grenze:700&display=swap" rel="stylesheet" />
    <link href="{{ App\Support\GameTheme::fontUrl() }}" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        @keyframes float-slow {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-12px); }
        }
        @keyframes fade-in-up {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes pulse-glow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.4); }
            50% { box-shadow: 0 0 0 12px rgba(255, 255, 255, 0); }
        }
        .animate-float-slow { animation: float-slow 5s ease-in-out infinite; }
        .animate-fade-in-up { animation: fade-in-up 0.8s ease-out forwards; }
        .animate-pulse-glow { animation: pulse-glow 2.5s infinite; }
        .delay-100 { animation-delay: 0.1s; opacity: 0; }
        .delay-200 { animation-delay: 0.2s; opacity: 0; }
        .delay-300 { animation-delay: 0.3s; opacity: 0; }

        /* Phone frame for game mockups */
        .phone-frame {
            border-radius: 2rem;
            border: 8px solid #1a1a1a;
            background: #fff;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3), 0 0 0 2px rgba(255,255,255,0.1);
            overflow: hidden;
            max-width: 280px;
            margin: 0 auto;
        }
        .phone-frame::before {
            content: '';
            display: block;
            position: relative;
            z-index: 1;
            height: 18px;
            background: #1a1a1a;
            border-bottom-left-radius: 14px;
            border-bottom-right-radius: 14px;
            width: 110px;
            margin: -2px auto 0;
        }
    </style>
</head>
<body class="relative min-h-screen bg-bold-orange text-pale font-sans">
    <!-- HEADER -->
    <header class="absolute top-0 left-0 right-0 p-6 lg:p-8 text-sm z-20">
        @if (Route::has('login'))
            <nav class="flex items-center justify-end gap-1 sm:gap-3">
                <x-mailing-list-link class="inline-block px-3 sm:px-5 py-2 hover:bg-white/10 rounded-lg text-sm font-semibold transition-colors" />
                @auth
                    <a href="{{ url('/dashboard') }}"
                       class="inline-block px-5 py-2 bg-white/10 hover:bg-white/20 backdrop-blur-sm rounded-lg text-sm font-semibold transition-colors">
                        Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}"
                       class="inline-block px-3 sm:px-5 py-2 hover:bg-white/10 rounded-lg text-sm font-semibold transition-colors">
                        Log in
                    </a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}"
                           class="inline-block px-5 py-2 bg-white text-bold-orange hover:scale-105 rounded-lg text-sm font-bold transition-transform">
                            Sign up
                        </a>
                    @endif
                @endauth
            </nav>
        @endif
    </header>

    <!-- HERO -->
    <section class="relative overflow-hidden pt-20 pb-10 lg:pt-24 lg:pb-14">
        <!-- Floating background bits -->
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            @for($i = 0; $i < 12; $i++)
                <div class="absolute w-2 h-2 bg-white/10 rounded-full animate-float-slow"
                     style="left: {{ rand(5, 95) }}%; top: {{ rand(5, 95) }}%; animation-delay: {{ rand(0, 4000) }}ms; animation-duration: {{ rand(4000, 7000) }}ms;"></div>
            @endfor
        </div>

        <div class="relative z-10 max-w-5xl mx-auto px-6">
            <div class="grid md:grid-cols-2 gap-8 md:gap-12 items-center">
                {{-- Left: logo rectangle, left-aligned to match the first game's h2 below --}}
                <div class="flex justify-center md:justify-start animate-fade-in-up">
                    <div class="w-full max-w-[200px] sm:max-w-[240px] md:max-w-xs">
                        <x-icons.big-logo class="w-full h-auto" />
                    </div>
                </div>

                {{-- Right: headline + CTAs, same column width as the logo --}}
                <div class="text-center md:text-left">
                    <h1 class="text-3xl md:text-4xl font-bold leading-tight mb-4 animate-fade-in-up delay-100">
                        Brainy social games for groups of any size
                    </h1>

                    <p class="text-lg md:text-xl opacity-90 max-w-xl md:max-w-none leading-relaxed mb-6 mx-auto md:mx-0 animate-fade-in-up delay-200">
                        Like Jackbox, but smarter, free, and web-based
                    </p>

                    <div class="flex flex-col sm:flex-row gap-3 justify-center md:justify-start animate-fade-in-up delay-300">
                        @auth
                            <a href="{{ url('/dashboard') }}"
                               class="inline-block bg-white text-bold-orange font-bold py-3 px-6 rounded-xl hover:scale-105 transition-transform animate-pulse-glow">
                                Open dashboard
                            </a>
                        @else
                            <a href="{{ route('register') }}"
                               class="inline-block bg-white text-bold-orange font-bold py-3 px-6 rounded-xl hover:scale-105 transition-transform animate-pulse-glow">
                                Create a free account
                            </a>
                            <a href="{{ route('login') }}"
                               class="inline-block border-2 border-white/40 hover:border-white text-white font-bold py-3 px-6 rounded-xl transition-colors">
                                Log in
                            </a>
                        @endauth
                    </div>

                    <p class="mt-4 text-xs opacity-70 animate-fade-in-up delay-300">
                        made by
                        <x-catacombian-link class="underline hover:opacity-100"> Games</x-catacombian-link>
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- GAMES, most popular first. Those without a look of their own are on alternating backgrounds. -->
    @php($on_orange = false)
    @foreach ($games as $game)
        @if (App\Support\GameTheme::exists(Str::afterLast($game, '.')))
            <x-dynamic-component :component="$game" :phone-first="$loop->even" />
        @else
            <x-dynamic-component :component="$game" :phone-first="$loop->even" :on-orange="$on_orange" />
            @php($on_orange = ! $on_orange)
        @endif
    @endforeach

    <!-- "MORE COMING" + FINAL CTA -->
    <section class="py-16 lg:py-24 {{ $on_orange ? 'bg-bold-orange text-pale' : 'bg-pale text-zinc-900' }}">
        <div class="max-w-3xl mx-auto px-6 text-center">
            <h2 class="text-2xl md:text-3xl font-bold mb-3">And there's more cooking.</h2>
            <p class="text-base md:text-lg opacity-90 mb-8 leading-relaxed">
                We have a growing roster of game modes: short ones for parties, long ones for conferences,
                and weird experiments in between. New games drop on a regular cadence.
            </p>

            @auth
                <a href="{{ url('/dashboard') }}"
                   class="inline-block {{ $on_orange ? 'bg-white text-bold-orange' : 'bg-bold-orange text-white' }} font-bold py-4 px-8 rounded-xl hover:scale-105 transition-transform">
                    Open dashboard →
                </a>
            @else
                <a href="{{ route('register') }}"
                   class="inline-block {{ $on_orange ? 'bg-white text-bold-orange' : 'bg-bold-orange text-white' }} font-bold py-4 px-8 rounded-xl hover:scale-105 transition-transform">
                    Create a free account →
                </a>
                <p class="mt-4 text-xs opacity-80">No credit card. No app. No nonsense.</p>
            @endauth
        </div>
    </section>

    <!-- FOOTER -->
    <footer class="bg-zinc-900 text-pale/70 py-8">
        <div class="max-w-3xl mx-auto px-6 text-xs leading-relaxed">
            <div class="mb-8 flex flex-wrap items-center justify-between gap-x-8 gap-y-4 text-pale">
                <x-catacombian-link class="text-4xl leading-none hover:opacity-80" />
                <x-mailing-list-link class="inline-block rounded-xl bg-bold-orange px-6 py-3 text-base font-bold text-white hover:scale-105 transition-transform" />
            </div>
            <h2 class="font-semibold tracking-wide uppercase text-[11px] mb-2">Privacy Policy</h2>
            <p class="mb-4">
                We collect the information needed to create your account and run the game.
                We do not sell your data. Enjoy the game!
            </p>
            <p class="text-[10px] opacity-60">© {{ date('Y') }} <x-catacombian-link class="underline hover:opacity-100"> Games</x-catacombian-link>. The Social Game™.</p>
        </div>
    </footer>

    {{-- Livewire brings Alpine, which the game previews need --}}
    @livewireScripts
</body>
</html>
