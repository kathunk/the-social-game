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

        return response()->json([
            'created' => $this->countByGameMode($excludedGameIds, $windows, 'games.created_at'),
            'completed' => $this->countByGameMode($excludedGameIds, $windows, 'games.updated_at', 'ended'),
        ]);
    }

    /**
     * Games have no ended_at column, so "completed" windows on updated_at —
     * the timestamp GameEnded::handle() bumps when it sets status to 'ended'.
     */
    private function countByGameMode(array $excludedGameIds, array $windows, string $timestampColumn, ?string $status = null): array
    {
        $result = [];

        foreach ($windows as $label => $since) {
            $result[$label] = Game::query()
                ->leftJoin('game_modes', 'games.game_mode_id', '=', 'game_modes.id')
                ->whereNotIn('games.id', $excludedGameIds)
                ->when($status, fn ($query) => $query->where('games.status', $status))
                ->when($since, fn ($query) => $query->where($timestampColumn, '>=', $since))
                ->selectRaw("coalesce(game_modes.name, 'Unknown') as game_mode, count(*) as count")
                ->groupBy('game_mode')
                ->orderByDesc('count')
                ->pluck('count', 'game_mode');
        }

        return $result;
    }

    /**
     * A game is only excluded if it has no real players at all. Admin email
     * alone isn't a signal: the creating user is always added as both admin
     * and player, and real hosted games are often bot-filled to top off empty
     * seats (see FillGameWithBots) without becoming fake games.
     */
    private function excludedGameIds(): array
    {
        $gamesWithRealPlayers = DB::table('players')
            ->join('users', 'players.user_id', '=', 'users.id')
            ->where('users.email', 'not like', '%@bot.bot')
            ->whereNotIn('users.email', self::EXCLUDED_EMAILS)
            ->pluck('players.game_id');

        return DB::table('players')
            ->whereNotIn('game_id', $gamesWithRealPlayers)
            ->pluck('game_id')
            ->unique()
            ->values()
            ->all();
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
