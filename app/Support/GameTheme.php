<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameMode;
use Illuminate\Support\Str;

/**
 * Which game's look the current page should wear, if any. The look itself is CSS, in
 * resources/css/game-themes.css. Games without one keep the site's normal look.
 */
class GameTheme
{
    const PAGES = ['pre-game-lobby', 'game-dashboard', 'teams.show', 'players.show', 'games.mods', 'games.modifier-configurations'];

    /** Typefaces to fetch from Bunny Fonts. Elephant in the Room's is loaded by the CSS. */
    const FONTS = [
        'hot-takes' => 'bowlby-one:400|archivo:400,500,700',
        'commonwealths' => 'grenze-gotisch:700|almendra:400,700|alegreya-sans:400,500,700',
        'elephant' => '',
        'pecking-order' => 'shrikhand:400|jost:400,500,700',
    ];

    public function __construct(public string $key, public string $name, public bool $is_lobby) {}

    public static function exists(string $key): bool
    {
        return isset(self::FONTS[$key]);
    }

    /** The look of the game that a list mentions, if it has one */
    public static function keyFor(?GameMode $mode): ?string
    {
        if (! $mode) {
            return null;
        }

        $card = GameModeCardRegistry::groupForDisplay(collect([$mode]))->first()['component'];
        $key = Str::afterLast($card, '.');

        return self::exists($key) ? $key : null;
    }

    public static function current(): ?self
    {
        $game = request()->route('game');

        if (! $game || ! request()->routeIs(...self::PAGES)) {
            return null;
        }

        $mode = ($game instanceof Game ? $game : Game::find($game))?->gameMode;

        $key = self::keyFor($mode);

        return $key ? new self($key, $mode->name, request()->routeIs('pre-game-lobby')) : null;
    }

    /**
     * The picture that chat apps and social sites show for a link to this page. A mode with a picture of its own
     * (Blood Oaths) gets that, and others get their family's. Pages that aren't about a game get the site's.
     */
    public static function previewImage(): string
    {
        $theme = self::current();

        // Guests who follow a "Play now" link land on the sign up page
        $keys = $theme ? [Str::slug($theme->name), $theme->key] : [self::invitedTo()];

        foreach (array_filter($keys) as $key) {
            if (is_file(public_path("images/previews/$key.jpg"))) {
                return asset("images/previews/$key.jpg");
            }
        }

        return asset('images/OG.png');
    }

    /**
     * The game that a guest was on their way to play when they were sent to sign up. It's in the address, because
     * the apps that fetch link previews keep no session. ("game" is taken: it's the id of a game to join.)
     */
    public static function invitedTo(): ?string
    {
        $key = request()->routeIs('register') ? request()->query('play') : null;

        return is_string($key) && self::exists($key) ? $key : null;
    }

    /** One game's typefaces, or those of every game */
    public static function fontUrl(?string $key = null): ?string
    {
        $families = $key ? self::FONTS[$key] : implode('|', array_filter(self::FONTS));

        return $families ? 'https://fonts.bunny.net/css?family='.$families.'&display=swap' : null;
    }
}
