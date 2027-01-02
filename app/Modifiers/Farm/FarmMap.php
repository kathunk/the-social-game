<?php

namespace App\Modifiers\Farm;

use App\Challenges\Support\Farm\FarmClock;
use App\Challenges\Support\Farm\SwampPeople;
use App\Events\Farm\PlayerMovedInFarm;
use App\Events\Farm\VolcanoErupted;
use App\Events\GameUpdatedForReverb;
use App\Models\Game;
use App\Models\Player;
use App\Modifiers\BaseModifierClass;
use Thunk\Verbs\Facades\Verbs;

class FarmMap extends BaseModifierClass
{
    const NAME = 'Farm Map';

    const DESCRIPTION = 'The map for the farm game.';

    const TYPE = 'team';

    // in rounds
    const CROP_STAGE_LENGTH = 2 / 5;

    // one for each stage length since planting, and then the field is gone
    const CROP_STAGES = ['seedlings', 'sprouts', 'mature', 'mature', 'mature', 'rotted'];

    const EMPTY_FIELD = [
        'owner_team_id' => null,
        'level' => null,
        'planted_at' => null,
        'harvested' => 0,
        'stage' => null,
        'quantity' => 0,
    ];

    // 'north' is up on the map. Each entry is the step to the neighboring space and the side it touches.
    const SIDES = [
        'north' => ['x' => 0, 'y' => -1, 'opposite' => 'south'],
        'east' => ['x' => 1, 'y' => 0, 'opposite' => 'west'],
        'south' => ['x' => 0, 'y' => 1, 'opposite' => 'north'],
        'west' => ['x' => -1, 'y' => 0, 'opposite' => 'east'],
    ];

    public static function key(): string
    {
        return 'farm_map';
    }

    public function isInvalidForTemplate(
        array $challenges,
        array $modifiers,
        string $type,
        array $team_names
    ) {
        if (! in_array(FarmTeams::key(), $modifiers)) {
            return 'Farm teams modifier is required to run this modifier';
        }

        return false;
    }

    public function dataArrayForState(?Game $game = null): array
    {
        $map_size = 200;
        $spaces_per_row = 10;

        $spaces = collect()->times($map_size, function ($i) use ($spaces_per_row) {
            $y = intdiv($i - 1, $spaces_per_row);
            $x = ($i - 1) % $spaces_per_row;

            return [
                'y-index' => $y,
                'x-index' => $x,
                'type' => collect(['grass', 'desert', 'swamp', 'mountain'])->random(),
                'player_ids' => [],
                'field_status' => [
                    'owner_team_id' => null,
                    'level' => null,
                    'planted_at' => null,
                    'harvested' => 0,
                ],
                'river_sides' => [],
                'bridge_sides' => [],
                'road_exists' => false,
                'walls_exist' => false,
                'mill_exists' => false,
                'watchtower_exists' => false,
                'trap_status' => [
                    'owner_team_id' => null,
                    'level' => null,
                    'status' => null,
                    'sprung_at' => null,
                ],
                'silo_status' => [
                    'level' => null,
                    'owner_team_id' => null,
                    'amount' => 0,
                    'flour' => 0,
                    'capacity' => 0,
                ],
                'stash_status' => [
                    'player_owner_id' => null,
                    'amount' => rand(1, 10) > 9 ? rand(1, 20) : 0,
                    'flour' => 0,
                ],
                'npc' => null,
                'swamp_person' => null,
                'visited_by_player_ids' => [],
                'seen_by_player_ids' => [],
                'history' => [
                    // [
                    // 'farm_time' => 1.5,
                    // 'emoji' => '🌾',
                    // 'message' => 'Player planted a level 1 farm',
                    // ],
                ],
            ];
        });

        $quadrant_1_spaces = $spaces->filter(fn ($space) => $space['x-index'] > 0
            && $space['x-index'] < $spaces_per_row / 2 - 2
            && $space['y-index'] > 0
            && $space['y-index'] < $map_size / $spaces_per_row / 2 - 2
        );
        $quadrant_2_spaces = $spaces->filter(fn ($space) => $space['x-index'] > $spaces_per_row / 2 + 1
            && $space['x-index'] < $spaces_per_row - 1
            && $space['y-index'] > 0
            && $space['y-index'] < $map_size / $spaces_per_row / 2 - 2
        );

        $quadrant_3_spaces = $spaces->filter(fn ($space) => $space['x-index'] > 0
            && $space['x-index'] < $spaces_per_row / 2 - 2
            && $space['y-index'] > $map_size / $spaces_per_row / 2 + 2
            && $space['y-index'] < $map_size - 1
        );
        $quadrant_4_spaces = $spaces->filter(fn ($space) => $space['x-index'] > $spaces_per_row / 2 + 1
            && $space['x-index'] < $spaces_per_row - 1
            && $space['y-index'] > $map_size / $spaces_per_row / 2 + 2
            && $space['y-index'] < $map_size - 1
        );

        $volcano_quadrant = collect([1, 2, 3, 4])->random();
        $volcano_space = match ($volcano_quadrant) {
            1 => $quadrant_1_spaces->random(),
            2 => $quadrant_2_spaces->random(),
            3 => $quadrant_3_spaces->random(),
            4 => $quadrant_4_spaces->random(),
        };

        $tunnel_quadrant = collect([1, 2, 3, 4])->reject(fn ($q) => $q === $volcano_quadrant)->random();
        $tunnel_space = match ($tunnel_quadrant) {
            1 => $quadrant_1_spaces->random(),
            2 => $quadrant_2_spaces->random(),
            3 => $quadrant_3_spaces->random(),
            4 => $quadrant_4_spaces->random(),
        };

        $town_anchor_space = $spaces->filter(fn ($space) => $space['x-index'] === ($spaces_per_row / 2) - 1
            && $space['y-index'] === $map_size / $spaces_per_row / 2
        )->first();

        $rounds = $game ? count($game->gameTemplate->challenges) : 1;

        $spaces = $spaces->map(function ($space) use ($rounds, $volcano_space, $tunnel_space, $town_anchor_space) {
            $x = $space['x-index'];
            $y = $space['y-index'];

            if ($x === $tunnel_space['x-index'] && $y === $tunnel_space['y-index']) {
                $space['type'] = 'tunnel';
            }

            if ($x === $volcano_space['x-index'] && $y === $volcano_space['y-index']) {
                $space['type'] = 'volcano';
                $space['erupts_at'] = self::randomEruptionTimes($rounds);
                $space['eruptions'] = 0;
            }

            if ($x === $volcano_space['x-index'] && ($y === $volcano_space['y-index'] + 1 || $y === $volcano_space['y-index'] - 1)) {
                $space['type'] = 'fertile_ashland';
            }

            if ($y === $volcano_space['y-index'] && ($x === $volcano_space['x-index'] + 1 || $x === $volcano_space['x-index'] - 1)) {
                $space['type'] = 'fertile_ashland';
            }

            if ($x === $town_anchor_space['x-index'] && $y === $town_anchor_space['y-index']) {
                $space['type'] = 'town';
                $space['npc'] = 'professor';
            }

            if ($x === $town_anchor_space['x-index'] + 1 && $y === $town_anchor_space['y-index']) {
                $space['type'] = 'town';
                $space['npc'] = 'crier';
            }

            if ($x === $town_anchor_space['x-index'] && $y === $town_anchor_space['y-index'] + 1) {
                $space['type'] = 'town';
                $space['npc'] = 'priest';
            }

            if ($x === $town_anchor_space['x-index'] + 1 && $y === $town_anchor_space['y-index'] + 1) {
                $space['type'] = 'town';
                $space['npc'] = 'broker';
            }

            return $space;
        });

        $river_path = self::generateRiverPath(
            columns: $spaces_per_row,
            rows: intdiv($map_size, $spaces_per_row),
            town_center: [$town_anchor_space['x-index'] + 1, $town_anchor_space['y-index'] + 1],
        );

        return SwampPeople::place(self::addRiver($spaces->toArray(), $river_path), $rounds);
    }

    public static function removeBridge(array $spaces, int $x, int $y, string $side): array
    {
        $step = self::SIDES[$side];

        return collect($spaces)->map(function ($space) use ($x, $y, $side, $step) {
            if ($space['x-index'] === $x && $space['y-index'] === $y) {
                $space['bridge_sides'] = array_values(array_diff($space['bridge_sides'], [$side]));
            }

            if ($space['x-index'] === $x + $step['x'] && $space['y-index'] === $y + $step['y']) {
                $space['bridge_sides'] = array_values(array_diff($space['bridge_sides'], [$step['opposite']]));
            }

            return $space;
        })->toArray();
    }

    /**
     * The river runs along the borders between spaces, so its path is a list of corners:
     * corner [x, y] is the top-left corner of the space at x-index x, y-index y.
     *
     * It wanders at random from the west edge to the east edge without touching itself or
     * the north and south edges. Wanders that get stuck or miss the town are thrown away
     * (about 13 in 14), which keeps every valid river possible without steering it.
     */
    public static function generateRiverPath(int $columns, int $rows, array $town_center): array
    {
        while (true) {
            $y = rand(1, $rows - 1);
            $path = [[0, $y], [1, $y]];

            while (true) {
                [$x, $y] = end($path);

                if ($x === $columns) {
                    break;
                }

                $options = collect([[$x + 1, $y], [$x - 1, $y], [$x, $y + 1], [$x, $y - 1]])
                    ->filter(fn ($corner) => $corner[0] > 0
                        && $corner[1] > 0
                        && $corner[1] < $rows
                        && ! in_array($corner, $path)
                    );

                if ($options->isEmpty()) {
                    continue 2;
                }

                $path[] = $options->random();
            }

            if (in_array($town_center, $path)) {
                return $path;
            }
        }
    }

    public static function addRiver(array $spaces, array $river_path): array
    {
        foreach (array_slice($river_path, 1) as $index => [$x, $y]) {
            [$previous_x, $previous_y] = $river_path[$index];

            // a horizontal stretch has spaces above and below it, a vertical one has spaces left and right
            [$space_x, $space_y, $side] = $previous_y === $y
                ? [min($previous_x, $x), $y, 'north']
                : [$x, min($previous_y, $y), 'west'];

            $spaces = self::addToSide($spaces, $space_x, $space_y, $side, 'river_sides');
        }

        // the town builds its own bridges
        foreach ($spaces as $space) {
            if ($space['type'] !== 'town') {
                continue;
            }

            foreach ($space['river_sides'] as $side) {
                $spaces = self::addToSide($spaces, $space['x-index'], $space['y-index'], $side, 'bridge_sides');
            }
        }

        return $spaces;
    }

    /**
     * A river or bridge belongs to the border between two spaces, so both of them record it.
     */
    public static function addToSide(array $spaces, int $x, int $y, string $side, string $property): array
    {
        $step = self::SIDES[$side];

        return collect($spaces)->map(function ($space) use ($x, $y, $side, $property, $step) {
            if ($space['x-index'] === $x && $space['y-index'] === $y) {
                $space[$property] = array_values(array_unique([...$space[$property], $side]));
            }

            if ($space['x-index'] === $x + $step['x'] && $space['y-index'] === $y + $step['y']) {
                $space[$property] = array_values(array_unique([...$space[$property], $step['opposite']]));
            }

            return $space;
        })->toArray();
    }

    /**
     * FarmActions draws the map, so that the map and what you can do there are one card.
     */
    public function frontendComponent(Player $player): array
    {
        return [];
    }

    /**
     * Everything that FarmActions needs to draw the map for a player.
     */
    public function mapFor(Player $player, array $player_space): array
    {
        return [
            'spaces' => $this->currentSpaces(),
            'accessible_spaces' => $this->accessibleSpaces($player, $this->modifier->modifier_data, $player_space),
            'scoutable_spaces' => $this->scoutableSpaces($player_space, $this->playerSkills($player)),
            'hud' => $this->hud($player),
        ];
    }

    public function frontendComponentForDedicatedPage(Player $player): array
    {
        // how far back a Scout can see, in rounds
        $scout_level = $this->playerSkills($player)['Scout'];
        $rounds_to_show = match ($scout_level) {
            1 => 4 / 5,
            2 => 2,
            3 => null,
        };

        $current_round_number = $this->modifier->game->currentChallenge->round_number;
        $show_since = $rounds_to_show === null
            ? 1
            : max(1, FarmClock::now($this->modifier->game->state()) - $rounds_to_show);

        $history = collect($this->playerSpace($player)['history'])
            ->filter(fn ($event) => $event['farm_time'] >= $show_since);

        $rounds = collect(range((int) floor($show_since), $current_round_number))->mapWithKeys(fn ($round_number) => [
            $round_number => $history
                ->filter(fn ($event) => (int) floor($event['farm_time']) === $round_number)
                ->sortByDesc('farm_time')
                ->map(fn ($event) => ['emoji' => $event['emoji'], 'message' => $event['message']])
                ->values()
                ->toArray(),
        ]);

        return $this->form()
            ->title('Space History')
            ->subtitle(match ($scout_level) {
                1 => 'Showing history from the last 4/5 of a round',
                2 => 'Showing history from the last 2 rounds',
                3 => 'Showing complete history',
            })
            ->farmHistory($rounds->toArray())
            ->build();
    }

    public function resolveMidRoundEvents(): void
    {
        $next_eruption_at = $this->nextEruptionAt();

        if ($next_eruption_at === null || FarmClock::now($this->modifier->game->state()) < $next_eruption_at) {
            return;
        }

        VolcanoErupted::fire(
            game_id: $this->modifier->game_id,
            modifier_id: $this->modifier->id,
            farm_time: $next_eruption_at,
        );

        Verbs::commit();

        event(new GameUpdatedForReverb($this->modifier->game->fresh()));
    }

    public function nextEruptionAt(): ?float
    {
        $volcano = collect($this->modifier->modifier_data)->firstWhere('type', 'volcano');

        return $volcano['erupts_at'][$volcano['eruptions'] ?? 0] ?? null;
    }

    /**
     * The volcano erupts 2 to 4 times, at any moment in the game.
     */
    public static function randomEruptionTimes(int $rounds): array
    {
        return collect()
            ->times(rand(2, 4), fn () => 1 + $rounds * mt_rand() / (mt_getrandmax() + 1))
            ->sort()
            ->values()
            ->toArray();
    }

    public static function destroyBridgesTouchingAshland(array $spaces, float $farm_time): array
    {
        $ashland = collect($spaces)
            ->filter(fn ($space) => $space['type'] === 'fertile_ashland')
            ->map(fn ($space) => [$space['x-index'], $space['y-index']]);

        return collect($spaces)->map(function ($space) use ($ashland, $farm_time) {
            $is_ashland = $ashland->contains([$space['x-index'], $space['y-index']]);

            $destroyed = collect($space['bridge_sides'])->filter(fn ($side) => $is_ashland || $ashland->contains([
                $space['x-index'] + self::SIDES[$side]['x'],
                $space['y-index'] + self::SIDES[$side]['y'],
            ]));

            foreach ($destroyed as $side) {
                $space['history'][] = [
                    'farm_time' => $farm_time,
                    'emoji' => '🌋',
                    'message' => 'Volcano destroyed the '.$side.' bridge.',
                ];
            }

            $space['bridge_sides'] = collect($space['bridge_sides'])->diff($destroyed)->values()->toArray();

            return $space;
        })->toArray();
    }

    // data helpers

    /**
     * Every space as it is right now.
     */
    public function currentSpaces(): array
    {
        return self::spacesAt($this->modifier->modifier_data, FarmClock::now($this->modifier->game->state()));
    }

    public static function spacesAt(array $spaces, float $farm_time): array
    {
        return SwampPeople::appear(
            collect($spaces)
                ->map(fn ($space) => collect(self::spaceAt($space, $farm_time))->except('erupts_at')->toArray())
                ->toArray(),
            $farm_time,
        );
    }

    /**
     * Crops and sprung traps change as time passes, so we only store when they started.
     * This fills in what they look like at a given farm time.
     */
    public static function spaceAt(array $space, float $farm_time): array
    {
        $sprung_at = $space['trap_status']['sprung_at'] ?? null;

        if ($sprung_at !== null && $farm_time >= $sprung_at + self::CROP_STAGE_LENGTH) {
            $space['trap_status'] = ['owner_team_id' => null, 'level' => null, 'status' => null, 'sprung_at' => null];
        }

        $field = $space['field_status'];
        $planted_at = $field['planted_at'] ?? null;

        // the small nudge stops float rounding from holding back a stage that's due exactly now
        $stage = $planted_at === null
            ? null
            : self::CROP_STAGES[(int) floor(($farm_time - $planted_at) / self::CROP_STAGE_LENGTH + 0.000001)] ?? null;

        if ($stage === null) {
            $space['field_status'] = self::EMPTY_FIELD;

            return $space;
        }

        $crop = 5 * $field['level'] * ($space['type'] === 'fertile_ashland' ? 2 : 1);

        $space['field_status'] = [
            ...$field,
            'stage' => $stage,
            'quantity' => $stage === 'mature' ? $crop - $field['harvested'] : 0,
            'ripens_at' => $planted_at + array_search('mature', self::CROP_STAGES) * self::CROP_STAGE_LENGTH,
            'rots_at' => $planted_at + array_search('rotted', self::CROP_STAGES) * self::CROP_STAGE_LENGTH,
        ];

        return $space;
    }

    public static function allowsSilos(array $space): bool
    {
        return ! in_array($space['type'], ['swamp', 'volcano', 'ash_heap', 'town']);
    }

    /**
     * Mills need a river along the space's border to turn their wheel.
     */
    public static function allowsMills(array $space): bool
    {
        return self::allowsSilos($space) && $space['river_sides'] !== [];
    }

    /**
     * Whether a player on one space can scout the other, counting steps and not diagonals.
     */
    public static function isInScoutingRange(array $player_space, array $space, int $scout_level): bool
    {
        $distance = abs($space['x-index'] - $player_space['x-index']) + abs($space['y-index'] - $player_space['y-index']);

        return $distance > 0 && $distance <= $scout_level + 1 + ($player_space['watchtower_exists'] ? 3 : 0);
    }

    /**
     * Records every space that a player can see from where they are.
     */
    public static function markSeenFrom(array $spaces, ?array $player_space, int $player_id, int $scout_level): array
    {
        if ($player_space === null) {
            return $spaces;
        }

        return collect($spaces)->map(function ($space) use ($player_space, $player_id, $scout_level) {
            $is_seen = self::label($space) === self::label($player_space) || self::isInScoutingRange($player_space, $space, $scout_level);

            if ($is_seen && ! in_array($player_id, $space['seen_by_player_ids'])) {
                $space['seen_by_player_ids'][] = $player_id;
            }

            return $space;
        })->toArray();
    }

    /**
     * Sides of a space that have river and no bridge.
     */
    public static function blockedSides(array $space): array
    {
        return array_values(array_diff($space['river_sides'], $space['bridge_sides']));
    }

    /**
     * Sides of a space with a bridge that players can destroy. Town bridges are protected.
     */
    public static function smashableSides(array $space, array $spaces): array
    {
        $town = collect($spaces)->where('type', 'town');

        if ($space['type'] === 'town') {
            return [];
        }

        return array_values(array_filter(
            $space['bridge_sides'],
            fn ($side) => ! $town->contains(fn ($town_space) => self::sideBetween($space, $town_space) === $side),
        ));
    }

    /**
     * The side of the origin that touches the destination, or null if they aren't adjacent.
     */
    public static function sideBetween(array $origin_space, array $destination_space): ?string
    {
        return collect(self::SIDES)->search(fn ($step) => $destination_space['x-index'] === $origin_space['x-index'] + $step['x']
            && $destination_space['y-index'] === $origin_space['y-index'] + $step['y']
        ) ?: null;
    }

    /**
     * What the player is carrying, which is always shown above the map.
     */
    protected function hud(Player $player): array
    {
        $farm_actions = $this->modifier->game->modifiers->firstWhere('class_key', FarmActions::key())->handler();
        $farm_skills = $this->modifier->game->modifiers->firstWhere('class_key', FarmSkills::key());
        $player_actions = $farm_actions->playerActions($player);

        return [
            'actions' => $player_actions['actions'],
            'limit' => $player_actions['action_limit'],
            'per_round' => $player_actions['actions_gained_per_round'],
            'next_action_at' => $farm_actions->nextActionAt($player_actions)?->getTimestampMs(),
            'seconds_per_action' => $farm_actions->secondsPerAction($player_actions),
            'grain' => $player_actions['grain'],
            'flour' => $player_actions['flour'],
            'capacity' => $player_actions['grain_capacity'],
            'xp' => $farm_skills->handler()->xp($player),
            'skills_url' => route('games.mods', ['game' => $player->game_id, 'modifier' => $farm_skills->id]),
        ];
    }

    public function playerSpace(Player $player)
    {
        return collect($this->currentSpaces())->first(fn ($space) => in_array($player->id, $space['player_ids']));
    }

    public function playerSkills(Player $player)
    {
        return $this->modifier->game->modifiers->firstWhere('class_key', FarmSkills::key())->modifier_data[$player->id]['skills'];
    }

    public function scoutableSpaces(?array $player_space, array $player_skills)
    {
        if ($player_space === null) {
            return [];
        }

        return collect($this->currentSpaces())
            ->filter(fn ($space) => self::isInScoutingRange($player_space, $space, $player_skills['Scout']))
            ->toArray();
    }

    /**
     * The name of a space on the map, such as B12.
     */
    public static function label(array $space): string
    {
        return chr(65 + $space['x-index']).($space['y-index'] + 1);
    }

    public function accessibleSpaces(Player $player, array $spaces, ?array $player_space = null)
    {
        if ($player_space === null) {
            return [];
        }

        if ($player_space['type'] === 'tunnel') {
            // return all spaces, except the player's space
            return collect($spaces)
                ->filter(fn ($space) => $space['x-index'] !== $player_space['x-index'] || $space['y-index'] !== $player_space['y-index'])
                ->mapWithKeys(function ($space) {
                    return [chr(65 + $space['x-index']).($space['y-index'] + 1) => chr(65 + $space['x-index']).($space['y-index'] + 1)];
                })->toArray();
        }

        $river_is_dry = $this->modifier->game->currentChallenge->handler()->riverIsDry();
        $blocked_sides = $river_is_dry ? [] : self::blockedSides($player_space);

        // adjacent spaces that aren't across an unbridged river
        return collect($spaces)
            ->filter(function ($space) use ($player_space, $blocked_sides) {
                $side = self::sideBetween($player_space, $space);

                return $side !== null && ! in_array($side, $blocked_sides);
            })
            ->mapWithKeys(function ($space) {
                $pretty = chr(65 + $space['x-index']).($space['y-index'] + 1);

                return [$pretty => $pretty];
            })->toArray();
    }

    // actions

    public function move(Player $player, array $params)
    {
        $space_string = $params['selected_space'];

        $x = ord($space_string[0]) - 65;
        $y = intval(substr($space_string, 1)) - 1;

        $space = collect($this->modifier->modifier_data)
            ->filter(fn ($space) => $space['x-index'] === $x && $space['y-index'] === $y)
            ->first();

        if (! $space) {
            throw new \Exception('Space not found');
        }

        $origin_space = $this->playerSpace($player);

        PlayerMovedInFarm::fire(
            game_id: $this->modifier->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            origin_space: $origin_space,
            destination_space: $space,
        );
    }

    public static function costToMove(?array $origin_space, array $destination_space, ?int $team_id)
    {
        if ($origin_space === null || $origin_space['type'] === 'tunnel' || $destination_space['type'] === 'town') {
            return 0;
        }

        // swamp people let the team that helped them through for free
        if ($team_id !== null && ($destination_space['swamp_person']['helped_by_team_id'] ?? null) === $team_id) {
            return 0;
        }

        $cost = 1;

        $cost += match ($destination_space['type']) {
            'mountain', 'swamp' => 1,
            default => 0,
        }
        // + match ($destination_space['walls_exist']) {
        //     true => 1,
        //     default => 0,
        // }
        + match ($origin_space['road_exists']) {
            true => -1,
            default => 0,
        };

        return max(0, $cost);
    }
}
