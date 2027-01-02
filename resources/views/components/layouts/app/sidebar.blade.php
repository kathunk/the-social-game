@php
    $theme = App\Support\GameTheme::current();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
        @if (($theme || request()->routeIs('dashboard')) && $fonts = App\Support\GameTheme::fontUrl($theme?->key))
            <link href="{{ $fonts }}" rel="stylesheet" />
        @endif
    </head>
    <body class="min-h-screen bg-light-orange" @if ($theme) data-game-theme="{{ $theme->key }}" @endif>
        @if ($theme)
            <x-game-themes.backdrop :look="$theme->key" />
        @endif

        @php
            $user = auth()->user();
        @endphp

        @if ($user)
            <flux:sidebar sticky stashable class="border-r border-zinc-200 dark:border-zinc-700 bg-white">

            <div class="flex items-center justify-between lg:justify-center">
                <div class="flex-1 lg:hidden"></div>
                <x-icons.little-logo class="pl-1" />
                <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />
            </div>

            <flux:navlist variant="outline">
                <flux:navlist.group :heading="__('Games')" class="grid">
                    <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>{{ __('Home') }}</flux:navlist.item>
                    @if ($user?->is_super_admin)
                        <flux:navlist.item icon="cog" :href="route('game-modes.index')" :current="request()->routeIs('game-modes.index')" wire:navigate>{{ __('Manage Game Modes') }}</flux:navlist.item>
                        <flux:navlist.item icon="puzzle-piece" :href="route('game-components.index')" :current="request()->routeIs('game-components.index')" wire:navigate>{{ __('All Components') }}</flux:navlist.item>
                    @endif
                </flux:navlist.group>
            </flux:navlist>

            <flux:spacer />

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="$user?->name"
                    :initials="$user?->initials()"
                    icon-trailing="chevrons-up-down"
                />

                <flux:menu class="w-[220px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg text-black dark:text-white"
                                    >
                                        {{ $user?->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ $user?->name }}</span>
                                    <span class="truncate text-xs">{{ $user?->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('settings.profile')" icon="cog" wire:navigate>{{ __('Settings') }}</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            @if ($theme && ! $theme->is_lobby)
                <span class="game-nameplate"><x-game-themes.name :look="$theme->key" :name="$theme->name" /></span>
                <flux:spacer />
            @endif

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()?->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ $user?->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ $user?->name }}</span>
                                    <span class="truncate text-xs">{{ $user?->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('settings.profile')" icon="cog" wire:navigate>{{ __('Settings') }}</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>
        @endif

        {{ $slot }}

        @fluxScripts
    </body>
</html>
