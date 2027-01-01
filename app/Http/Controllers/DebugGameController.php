<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only access to raw game data, for debugging live games.
 * See docs/debugging-production.md.
 *
 * Everything reads plain table rows, never Verbs states: loading a state can
 * replay events and write snapshots, and debugging must not touch the game.
 */
class DebugGameController extends Controller
{
    private const PRIVATE_KEYS = '/password|email|phone|webhook|push_subscription|telegram|stripe|(^|_)token$/i';

    private const LARGEST_SAFE_JSON_INTEGER = 9007199254740991;

    public function games(Request $request): JsonResponse
    {
        $this->authorizeRequest($request);

        return $this->respond([
            'games' => DB::table('games')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->orderByDesc('id')
                ->limit($this->limit($request, 25))
                ->get(),
        ]);
    }

    public function game(Request $request, string $game): JsonResponse
    {
        $this->authorizeRequest($request);

        $game = DB::table('games')->find($this->gameId($game));

        abort_unless($game, 404, 'Game not found. If it was nuked, its events are still at /events.');

        $rows = fn (string $table) => DB::table($table)->where('game_id', $game->id)->orderBy('id')->get();

        $admins = $rows('game_admins');
        $applications = $rows('game_applications');
        $players = $rows('players');

        $user_ids = collect([$admins, $applications, $players])->flatten(1)->pluck('user_id')->unique();

        return $this->respond([
            'game' => $game,
            'game_mode' => DB::table('game_modes')->find($game->game_mode_id),
            'game_template' => DB::table('game_templates')->find($game->game_template_id),
            'game_admins' => $admins,
            'game_applications' => $applications,
            'users' => DB::table('users')
                ->whereIn('id', $user_ids)
                ->get(['id', 'name', 'current_game_id', 'current_player_id']),
            'players' => $players,
            'teams' => $rows('teams'),
            'challenges' => $rows('challenges'),
            'modifiers' => $rows('modifiers'),
            'modifier_configurations' => $rows('modifier_configurations'),
        ]);
    }

    /**
     * Page with ?after=<last event id>, or ?order=desc&before=<last event id>.
     * Narrow with ?type=<part of the event's class name> and ?state_id=<player, team, etc>.
     */
    public function events(Request $request, string $game): JsonResponse
    {
        $this->authorizeRequest($request);

        $state_ids = $this->stateIds($this->gameId($game));
        $limit = $this->limit($request, 200);

        $events = DB::table('verb_events')
            ->whereIn('id', DB::table('verb_state_events')->select('event_id')->whereIn('state_id', $state_ids))
            ->when($request->query('state_id'), fn ($query, $id) => $query->whereIn(
                'id',
                DB::table('verb_state_events')->select('event_id')->where('state_id', $id),
            ))
            ->when($request->query('type'), fn ($query, $type) => $query->where('type', 'like', "%{$type}%"))
            ->when($request->query('after'), fn ($query, $id) => $query->where('id', '>', $id))
            ->when($request->query('before'), fn ($query, $id) => $query->where('id', '<', $id))
            ->orderBy('id', $request->query('order') === 'desc' ? 'desc' : 'asc')
            ->limit($limit + 1)
            ->get();

        return $this->respond([
            'has_more' => $events->count() > $limit,
            'events' => $events->take($limit),
        ]);
    }

    /**
     * The Verbs state last saved for the game and everything in it. Comparing
     * this to the rows from game() shows where a model and its state disagree.
     */
    public function snapshots(Request $request, string $game): JsonResponse
    {
        $this->authorizeRequest($request);

        return $this->respond([
            'snapshots' => DB::table('verb_snapshots')
                ->whereIn('state_id', $this->stateIds($this->gameId($game)))
                ->when($request->query('type'), fn ($query, $type) => $query->where('type', 'like', "%{$type}%"))
                ->orderBy('id')
                ->get(),
        ]);
    }

    /**
     * Rounds are progressed by queued jobs, so a stuck game often shows up here.
     * These aren't limited to one game. Payloads are left out, except for the job's name.
     */
    public function failedJobs(Request $request): JsonResponse
    {
        $this->authorizeRequest($request);

        return $this->respond([
            'failed_jobs' => DB::table('failed_jobs')
                ->orderByDesc('id')
                ->limit($this->limit($request, 25))
                ->get()
                ->map(fn ($job) => [
                    'id' => $job->id,
                    'job' => json_decode($job->payload, true)['displayName'] ?? null,
                    'queue' => $job->queue,
                    'failed_at' => $job->failed_at,
                    'exception' => $this->withoutQueryBindings($job->exception),
                ]),
        ]);
    }

    private function authorizeRequest(Request $request): void
    {
        $secret = config('services.debug_api.secret');

        abort_unless($secret && hash_equals($secret, (string) $request->header('X-Debug-Api-Secret')), 401);
    }

    private function limit(Request $request, int $default): int
    {
        return min(max($request->integer('limit', $default), 1), 1000);
    }

    /**
     * Accepts a game's id or its join code. An unknown id is passed through,
     * because a nuked game has no row but still has events.
     */
    private function gameId(string $game): string
    {
        return (string) (DB::table('games')->where('id', $game)->orWhere('code', $game)->value('id') ?? $game);
    }

    private function stateIds(string $game_id): Collection
    {
        return collect(['players', 'teams', 'challenges', 'modifiers', 'modifier_configurations', 'game_applications'])
            ->flatMap(fn ($table) => DB::table($table)->where('game_id', $game_id)->pluck('id'))
            ->push($game_id);
    }

    private function respond(array $data): JsonResponse
    {
        return response()
            ->json($this->clean(['server_time' => now()->toIso8601String()] + $data))
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Decodes JSON columns, hides personal details and credentials, and turns
     * snowflake ids into strings, since many JSON parsers round integers that big.
     */
    private function clean(mixed $value): mixed
    {
        if ($value instanceof Collection) {
            $value = $value->all();
        }

        if (is_string($value) && preg_match('/^\s*[\[{]/', $value) && json_validate($value)) {
            $value = json_decode($value);
        }

        if (is_object($value)) {
            return (object) $this->cleanEach((array) $value);
        }

        return match (true) {
            is_array($value) => $this->cleanEach($value),
            is_int($value) && abs($value) > self::LARGEST_SAFE_JSON_INTEGER => (string) $value,
            is_string($value) => preg_replace('/[\w.+-]+@[\w-]+(\.[\w-]+)+/', '[hidden]', $value),
            default => $value,
        };
    }

    private function cleanEach(array $values): array
    {
        foreach ($values as $key => $value) {
            $is_private = preg_match(self::PRIVATE_KEYS, (string) $key) && ! is_bool($value) && $value !== null;

            $values[$key] = $is_private ? '[hidden]' : $this->clean($value);
        }

        return $values;
    }

    private function withoutQueryBindings(string $exception): string
    {
        return preg_replace('/, SQL: .*?(?= in \/[^\n]+:\d+\nStack trace:|\z)/s', ', SQL: [hidden])', $exception);
    }
}
