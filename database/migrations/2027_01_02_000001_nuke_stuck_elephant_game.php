<?php

use App\Models\Game;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Thunk\Verbs\Facades\Verbs;

/**
 * Two requests started this Elephant in the Room rematch at the same moment
 * (2026-08-10), so two snapshots were saved for its challenge and its modifier.
 * Verbs refuses to load a state that has two snapshots, so every event on the
 * game throws: opening it is a 500, and so is the lobby's Nuke Game button.
 *
 * Its owner asked for the game to be nuked. Drop the older copies so that the
 * game's states load again, then nuke it the normal way.
 */
return new class extends Migration
{
    public int $game_id = 477470740979167232;

    public function up(): void
    {
        $game = Game::find($this->game_id);

        // Only production has this game
        if (! $game) {
            return;
        }

        DB::transaction(function () use ($game) {
            $state_ids = $game->challenges()->pluck('id')->concat($game->modifiers()->pluck('id'));

            DB::table('verb_snapshots')
                ->whereIn('state_id', $state_ids)
                ->orderByDesc('last_event_id')
                ->orderByDesc('id')
                ->get(['id', 'type', 'state_id'])
                ->groupBy(fn ($snapshot) => $snapshot->type.$snapshot->state_id)
                ->each(fn ($copies) => DB::table('verb_snapshots')
                    ->whereIn('id', $copies->skip(1)->pluck('id'))
                    ->delete());

            $game->nuke($game->admins->first());

            Verbs::commit();
        });
    }
};
