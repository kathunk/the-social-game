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

    public function userActivity(Request $request)
    {
        $secret = $request->header('X-Stats-Api-Secret');

        if (! $secret || $secret !== config('services.stats_api.secret')) {
            return response('Unauthorized', 401);
        }

        $since = $request->query('since')
            ? \Carbon\Carbon::parse($request->query('since'))
            : now()->subDays(30);

        $users = DB::table('users')
            ->whereNotIn('email', self::EXCLUDED_EMAILS)
            ->where('email', 'not like', '%@bot.bot')
            ->where('created_at', '>=', $since)
            ->orderByDesc('created_at')
            ->get(['id', 'name', 'email', 'provider_name', 'created_at']);

        $playerRows = DB::table('players')
            ->whereIn('user_id', $users->pluck('id'))
            ->get(['id', 'user_id', 'game_id']);

        $playerIdsByUser = $playerRows->groupBy('user_id')->map(fn ($rows) => $rows->pluck('id')->map(fn ($id) => (string) $id));
        $gameIdsByUser = $playerRows->groupBy('user_id')->map(fn ($rows) => $rows->pluck('game_id')->unique());

        $gameActionTypes = $this->gameActionEventTypes();

        $result = $users->map(function ($user) use ($playerIdsByUser, $gameIdsByUser, $gameActionTypes) {
            $playerIds = $playerIdsByUser->get($user->id, collect());
            $gameIds = $gameIdsByUser->get($user->id, collect());

            $playedAction = $playerIds->isNotEmpty() && $this->hasFiredGameAction($playerIds, $gameActionTypes);

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'login_provider' => $user->provider_name,
                'created_at' => $user->created_at,
                'games_joined' => $gameIds->count(),
                'played_game_action' => $playedAction,
            ];
        })->values();

        return response()->json($result);
    }

    /**
     * Game-mode-specific action events live under App\Events\<GameMode>\...,
     * distinguishing them from generic lobby/account events like App\Events\GameCreated.
     */
    private function gameActionEventTypes(): array
    {
        return DB::table('verb_events')
            ->distinct()
            ->pluck('type')
            ->filter(fn ($type) => substr_count($type, '\\') >= 3)
            ->values()
            ->all();
    }

    private function hasFiredGameAction($playerIds, array $gameActionTypes): bool
    {
        if (empty($gameActionTypes)) {
            return false;
        }

        return DB::table('verb_events')
            ->whereIn('type', $gameActionTypes)
            ->where(function ($query) use ($playerIds) {
                foreach ($playerIds as $playerId) {
                    $query->orWhere('data', 'like', "%{$playerId}%");
                }
            })
            ->exists();
    }
}
