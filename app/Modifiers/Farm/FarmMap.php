<?php

namespace App\Modifiers\Farm;

use App\Modifiers\BaseModifierClass;
use App\Events\Farm\PlayerMovedInFarm;
use App\Models\Game;
use App\Models\Player;
use App\States\GameState;
use App\States\TeamState;

class FarmMap extends BaseModifierClass
{
    const NAME = 'Farm Map';

    const DESCRIPTION = 'The map for the farm game.';

    const TYPE = 'team';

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
                    'stage' => null,
                    'quantity' => 0,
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
                'visited_by_player_ids' => [],
                'history' => [
                    // [
                    // 'round_number' => 1,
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

        $spaces = $spaces->map(function ($space) use ($volcano_space, $tunnel_space, $town_anchor_space) {
            $x = $space['x-index'];
            $y = $space['y-index'];

            if ($x === $tunnel_space['x-index'] && $y === $tunnel_space['y-index']) {
                $space['type'] = 'tunnel';
            }

            if ($x === $volcano_space['x-index'] && $y === $volcano_space['y-index']) {
                $space['type'] = 'volcano';
                $explosion_count = rand(2, 4);
                $space['explodes_on_rounds'] = collect(range(1, 28))->shuffle()->take($explosion_count)->toArray();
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
            }

            if ($x === $town_anchor_space['x-index'] && $y === $town_anchor_space['y-index'] + 1) {
                $space['type'] = 'town';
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

        return self::addRiver($spaces->toArray(), $river_path);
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

    public function frontendComponent(Player $player): array
    {
        // dd([
        //     // 'volcano' => collect($this->modifier->modifier_data)->filter(fn ($space) => $space['type'] === 'volcano')->first(),
        //     // 'tunnel' => collect($this->modifier->modifier_data)->filter(fn ($space) => $space['type'] === 'tunnel')->first(),
        //     'town' => collect($this->modifier->modifier_data)->filter(fn ($space) => $space['type'] === 'town'),
        //     // 'stash' => collect($this->modifier->modifier_data)->filter(fn ($space) => $space['stash_status']['player_owner_id'] === null && $space['stash_status']['amount'] > 0)->first(),
        // ]);

        if ($player->team_id === null) {
            return [];
        }

        $actions = $this->playerActions($player);
        $player_space = $this->playerSpace($player);
        $accessible_spaces = $this->accessibleSpaces($player, $this->modifier->modifier_data, $player_space);
        $player_skills = $this->playerSkills($player);

        return $this->form()
            ->farmMap(
                spaces: $this->modifier->modifier_data,
                player: $player,
                actions: $actions,
                player_space: $player_space,
                accessible_spaces: $accessible_spaces,
                scoutable_spaces: $this->scoutableSpaces($player_space, $player_skills),
            )
            ->build();
    }

    public function frontendComponentForDedicatedPage(Player $player): array
    {
        $limit_of_rounds_to_show = match ($this->playerSkills($player)['Scout']) {
            1 => 2,
            2 => 5,
            3 => null,
        };

        $current_round_number = $this->modifier->game->currentChallenge->round_number;
        $first_round_number = $limit_of_rounds_to_show
            ? max(1, $current_round_number - $limit_of_rounds_to_show + 1)
            : 1;

        $round_numbers_to_show = range($first_round_number, $current_round_number);

        $history = collect($this->playerSpace($player)['history']);

        if ($limit_of_rounds_to_show) {
            $history = $history->filter(fn ($event) => in_array($event['round_number'], $round_numbers_to_show));
        }

        $form = $this->form()
            ->title('Space History')
            ->when($limit_of_rounds_to_show !== null, fn ($form) => $form->subtitle('Showing up to last '.$limit_of_rounds_to_show.' rounds of history'))
            ->when($limit_of_rounds_to_show === null, fn ($form) => $form->subtitle('Showing complete history'));

        foreach ($round_numbers_to_show as $round_number) {
            $form->divider()
                ->title('Round '.$round_number);

            $events = $history->filter(fn ($event) => $event['round_number'] === $round_number);

            if ($events->isEmpty()) {
                $form->subtitle('No events for round '.$round_number);

                continue;
            }

            foreach ($events as $event) {
                $form->subtitle($event['emoji'].' '.$event['message']);
            }
        }

        return $form->build();
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $modifier_state = $game_state->modifiers()->firstWhere('class_key', self::key());

        $volcano_space = collect($modifier_state->modifier_data)->filter(fn ($space) => $space['type'] === 'volcano')->first();
        $explosion = in_array($game_state->currentChallenge()->round_number, $volcano_space['explodes_on_rounds']);

        $modifier_state->modifier_data = collect($modifier_state->modifier_data)->map(function ($space) use ($explosion, $game_state) {
            $new_field_stage = match ($space['field_status']['stage'] ?? null) {
                'seedlings' => 'sprouts',
                'sprouts' => 'mature_1',
                'mature_1' => 'mature_2',
                'mature_2' => 'mature_3',
                'mature_3' => 'rotted',
                'rotted' => null,
                null => null,
            };

            $new_field_quantity = match ($new_field_stage) {
                'mature_1' => match ($space['field_status']['level']) {
                    1 => 5,
                    2 => 10,
                    3 => 15,
                },
                'mature_2' => $space['field_status']['quantity'],
                'mature_3' => $space['field_status']['quantity'],
                default => 0,
                null => 0,
            };

            if ($space['type'] === 'fertile_ashland') {
                $new_field_quantity = $new_field_quantity * 2;
            }

            $space['field_status'] = [
                'level' => $new_field_stage === null ? null : $space['field_status']['level'],
                'owner_team_id' => $new_field_stage === null ? null : $space['field_status']['owner_team_id'],
                'stage' => $new_field_stage,
                'quantity' => $new_field_quantity,
            ];

            if (isset($space['trap_status']) && $space['trap_status']['status'] === 'sprung') {
                $space['trap_status'] = [
                    'level' => null,
                    'owner_team_id' => null,
                    'status' => null,
                ];
            }

            if (! in_array($space['type'], ['fertile_ashland', 'ash_heap'])) {
                return $space;
            }

            if ($explosion) {
                $field_level = $space['field_status']['level'];
                $field_quantity = $space['field_status']['quantity'];
                $silo_level = $space['silo_status']['level'];
                $silo_amount = $space['silo_status']['amount'];
                $silo_flour = $space['silo_status']['flour'];
                $road_exists = $space['road_exists'];
                $walls_exist = $space['walls_exist'];
                $watchtower_exists = $space['watchtower_exists'];
                $trap_status = $space['trap_status'];

                if ($field_level) {
                    $field_owner = TeamState::load($space['field_status']['owner_team_id']);
                    $space['history'][] = [
                        'round_number' => $game_state->currentChallenge()->round_number,
                        'emoji' => '🌋',
                        'message' => 'Volcano destroyed a level '.$field_level.' field with '.$field_quantity.' grain owned by '.$field_owner->name.'.',
                    ];
                }

                if ($silo_level) {
                    $silo_owner = TeamState::load($space['silo_status']['owner_team_id']);
                    $space['history'][] = [
                        'round_number' => $game_state->currentChallenge()->round_number,
                        'emoji' => '🌋',
                        'message' => 'Volcano destroyed a level '.$silo_level.' silo with '.$silo_amount.' grain and '.$silo_flour.' flour owned by '.$silo_owner->name.'.',
                    ];
                }

                if ($road_exists) {
                    $space['history'][] = [
                        'round_number' => $game_state->currentChallenge()->round_number,
                        'emoji' => '🌋',
                        'message' => 'Volcano destroyed a road.',
                    ];
                }

                if ($space['mill_exists']) {
                    $space['history'][] = [
                        'round_number' => $game_state->currentChallenge()->round_number,
                        'emoji' => '🌋',
                        'message' => 'Volcano destroyed a mill.',
                    ];
                }

                if ($walls_exist) {
                    $space['history'][] = [
                        'round_number' => $game_state->currentChallenge()->round_number,
                        'emoji' => '🌋',
                        'message' => 'Volcano destroyed a wall.',
                    ];
                }

                if ($watchtower_exists) {
                    $space['history'][] = [
                        'round_number' => $game_state->currentChallenge()->round_number,
                        'emoji' => '🌋',
                        'message' => 'Volcano destroyed a watchtower.',
                    ];
                }

                if ($trap_status['owner_team_id'] !== null) {
                    $trap_owner = TeamState::load($trap_status['owner_team_id']);
                    $space['history'][] = [
                        'round_number' => $game_state->currentChallenge()->round_number,
                        'emoji' => '🌋',
                        'message' => 'Volcano destroyed a trap owned by '.$trap_owner->name.'.',
                    ];
                }

                $space['field_status']['quantity'] = 0;
                $space['field_status']['stage'] = null;
                $space['field_status']['level'] = null;
                $space['field_status']['owner_team_id'] = null;

                $space['silo_status']['level'] = null;
                $space['silo_status']['owner_team_id'] = null;
                $space['silo_status']['amount'] = 0;
                $space['silo_status']['flour'] = 0;
                $space['silo_status']['capacity'] = 0;

                $space['road_exists'] = false;
                $space['walls_exist'] = false;
                $space['mill_exists'] = false;
                $space['watchtower_exists'] = false;
                $space['trap_status']['owner_team_id'] = null;
                $space['trap_status']['level'] = null;
                $space['trap_status']['status'] = null;
            }

            if (! $explosion && $space['type'] === 'ash_heap') {
                $space['type'] = 'fertile_ashland';
            }

            return $space;
        })->toArray();

        if ($explosion) {
            $modifier_state->modifier_data = $this->destroyBridgesTouchingAshland(
                $modifier_state->modifier_data,
                $game_state->currentChallenge()->round_number,
            );
        }
    }

    public function destroyBridgesTouchingAshland(array $spaces, int $round_number): array
    {
        $ashland = collect($spaces)
            ->filter(fn ($space) => $space['type'] === 'fertile_ashland')
            ->map(fn ($space) => [$space['x-index'], $space['y-index']]);

        return collect($spaces)->map(function ($space) use ($ashland, $round_number) {
            $is_ashland = $ashland->contains([$space['x-index'], $space['y-index']]);

            $destroyed = collect($space['bridge_sides'])->filter(fn ($side) => $is_ashland || $ashland->contains([
                $space['x-index'] + self::SIDES[$side]['x'],
                $space['y-index'] + self::SIDES[$side]['y'],
            ]));

            foreach ($destroyed as $side) {
                $space['history'][] = [
                    'round_number' => $round_number,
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
        return collect(self::SIDES)->search(fn ($step) => $origin_space['x-index'] + $step['x'] === $destination_space['x-index']
            && $origin_space['y-index'] + $step['y'] === $destination_space['y-index']
        ) ?: null;
    }

    public function playerActions(Player $player)
    {
        return $this->modifier->game->modifiers->firstWhere('class_key', FarmActions::key())->handler()->playerActions($player)['actions'];
    }

    public function playerSpace(Player $player)
    {
        return collect($this->modifier->modifier_data)->filter(fn ($space) => in_array($player->id, $space['player_ids']))->first();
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

        $scout_distance = $player_skills['Scout'] + 1;

        if ($player_space['watchtower_exists']) {
            $scout_distance = $scout_distance + 3;
        }

        $player_x = $player_space['x-index'];
        $player_y = $player_space['y-index'];

        // return spaces that are within scout distance using Manhattan distance (no diagonals)
        return collect($this->modifier->modifier_data)->filter(function ($space) use ($player_x, $player_y, $scout_distance) {
            $dx = abs($space['x-index'] - $player_x);
            $dy = abs($space['y-index'] - $player_y);

            // Manhattan distance: sum of absolute differences
            $manhattan_distance = $dx + $dy;

            return $manhattan_distance > 0 && $manhattan_distance <= $scout_distance;
        })->toArray();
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

        $blocked_sides = self::blockedSides($player_space);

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

    public static function costToMove(?array $origin_space, array $destination_space)
    {
        if ($origin_space === null || $destination_space['type'] === 'town') {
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
