<?php

namespace App\Models;

use Glhd\Bits\Database\HasSnowflakes;
use Illuminate\Database\Eloquent\Model;
use Thunk\Verbs\Facades\Verbs;

class GameMode extends Model
{
    use HasSnowflakes;

    protected $guarded = [];

    protected $casts = [
        'is_archived' => 'boolean',
        'is_public' => 'boolean',
        'players_can_join_late' => 'boolean',
        'skips_pre_game_lobby' => 'boolean',
        'has_notifications' => 'boolean',
    ];

    protected static function booted()
    {
        static::addGlobalScope('not_archived', function ($builder) {
            $builder->where('is_archived', false);
        });
    }

    public function gameTemplates()
    {
        return $this->hasMany(GameTemplate::class);
    }

    public function selectTemplateForUser(User $user)
    {
        $available_templates = $user->is_super_admin
            ? $this->gameTemplates
            : $this->gameTemplates->where('is_public', true);

        $played_template_ids = $user->games->pluck('template_id');

        $available_templates = $available_templates
            ->shuffle()
            ->sortBy(fn ($t) => $played_template_ids->filter(fn ($id) => $id === $t->id)->count());

        return $available_templates->first();
    }

    /** Opens a lobby for a new game of this mode, or starts it right away if the mode has no lobby */
    public function startGameFor(User $user): ?Game
    {
        $template = $this->selectTemplateForUser($user);

        if (! $template) {
            return null;
        }

        $game = Game::fromTemplate(
            template: $template,
            game_mode: $this,
            user: $user,
            requires_admin_approval_to_join: false,
            social_links: null,
        );

        // Instant-start modes skip the lobby entirely. Single-player modes
        // (max_players 1) always do — there's nobody to wait for — so they
        // don't depend on the flag being set. Guarded by min_players so a
        // misconfigured flag falls back safely.
        $skips_lobby = $this->skips_pre_game_lobby || $this->max_players === 1;

        if ($skips_lobby && $game->players()->count() >= ($this->min_players ?? 1)) {
            $game->fresh()->start();
            Verbs::commit();
        }

        return $game->fresh();
    }
}
