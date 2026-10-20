<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GameStatsController extends Controller
{
    private const EXCLUDED_EMAILS = [
        'john@thunk.dev',
        'johnrudolphdrexler@gmail.com',
    ];

    public function gamesCreated(Request $request)
    {
        $secret = $request->header('X-Stats-Api-Secret');

        if (! $secret || $secret !== config('services.stats_api.secret')) {
            return response('Unauthorized', 401);
        }

        $excludedGameIds = $this->excludedGameIds();

        $windows = [
            'last_30_days' => now()->subDays(30),
            'last_90_days' => now()->subDays(90),
            'all_time' => null,
        ];

        $result = [];

        foreach ($windows as $label => $since) {
            $result[$label] = Game::query()
                ->leftJoin('game_modes', 'games.game_mode_id', '=', 'game_modes.id')
                ->whereNotIn('games.id', $excludedGameIds)
                ->when($since, fn ($query) => $query->where('games.created_at', '>=', $since))
                ->selectRaw("coalesce(game_modes.name, 'Unknown') as game_mode, count(*) as count")
                ->groupBy('game_mode')
                ->orderByDesc('count')
                ->pluck('count', 'game_mode');
        }

        return response()->json($result);
    }

    private function excludedGameIds(): array
    {
        $fromPlayers = DB::table('players')
            ->join('users', 'players.user_id', '=', 'users.id')
            ->where(fn ($query) => $this->applyEmailFilter($query, 'users.email'))
            ->pluck('players.game_id');

        $fromAdmins = DB::table('game_admins')
            ->join('users', 'game_admins.user_id', '=', 'users.id')
            ->where(fn ($query) => $this->applyEmailFilter($query, 'users.email'))
            ->pluck('game_admins.game_id');

        return $fromPlayers->merge($fromAdmins)->unique()->values()->all();
    }

    private function applyEmailFilter($query, string $column)
    {
        return $query
            ->where($column, 'like', '%@bot.bot')
            ->orWhereIn($column, self::EXCLUDED_EMAILS);
    }
}
