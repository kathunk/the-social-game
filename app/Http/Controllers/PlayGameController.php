<?php

namespace App\Http\Controllers;

use App\Support\GameModeCardRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where "Play now" on the landing page leads. Guests sign up or log in first, then come back here.
 */
class PlayGameController extends Controller
{
    public function __invoke(Request $request, string $slug): RedirectResponse
    {
        $user = $request->user();
        $mode = GameModeCardRegistry::modeToPlay($slug);

        if (! $mode) {
            return redirect()->route('dashboard');
        }

        // Going back or reloading returns to the lobby they're still alone in, instead of opening another
        $game = $user->games()
            ->where('games.status', 'upcoming')
            ->where('games.game_mode_id', $mode->id)
            ->get()
            ->first(fn ($game) => $user->isGameAdmin($game) && $game->players()->count() === 1)
            ?? $mode->startGameFor($user);

        if (! $game) {
            return redirect()->route('dashboard');
        }

        return $game->status === 'active'
            ? redirect()->route('game-dashboard', $game)
            : redirect()->route('pre-game-lobby', $game);
    }
}
