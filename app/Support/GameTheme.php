<?php

namespace App\Support;

use App\Models\Game;

/**
 * MOCKUP. Which game's look the current page should wear, if any. The look itself is CSS, in
 * resources/css/game-themes.css. Games without one keep the site's normal look.
 */
class GameTheme
{
    const PAGES = ['pre-game-lobby', 'game-dashboard', 'teams.show', 'players.show', 'games.mods', 'games.modifier-configurations'];

    const FONTS = [
        'hot-takes' => 'bowlby-one:400|archivo:400,500,700',
        'commonwealths' => 'grenze-gotisch:700|almendra:400,700|alegreya-sans:400,500,700',
    ];

    public function __construct(public string $key, public string $name, public bool $is_lobby) {}

    public static function current(): ?self
    {
        $game = request()->route('game');

        if (! $game || ! request()->routeIs(...self::PAGES)) {
            return null;
        }

        $mode = ($game instanceof Game ? $game : Game::find($game))?->gameMode;

        if (! $mode) {
            return null;
        }

        $card = GameModeCardRegistry::groupForDisplay(collect([$mode]))->first()['component'];
        $key = str($card)->afterLast('.')->value();

        return isset(self::FONTS[$key]) ? new self($key, $mode->name, request()->routeIs('pre-game-lobby')) : null;
    }

    public function fontUrl(): string
    {
        return 'https://fonts.bunny.net/css?family='.self::FONTS[$this->key].'&display=swap';
    }
}
