<?php

namespace App\Events\Farm;

use App\Events\Traits\HasActiveGame;
use App\Events\Traits\HasModifier;
use App\Modifiers\Farm\FarmMap;
use App\States\ModifierState;
use App\States\TeamState;
use Thunk\Verbs\Event;

class VolcanoErupted extends Event
{
    use HasActiveGame, HasModifier;

    public float $farm_time;

    public function validate()
    {
        $volcano = collect($this->state(ModifierState::class)->modifier_data)->firstWhere('type', 'volcano');

        $this->assert(
            (float) ($volcano['erupts_at'][$volcano['eruptions']] ?? 0) === $this->farm_time,
            'The volcano is not due to erupt',
        );
    }

    public function applyToMap(ModifierState $map)
    {
        $spaces = collect($map->modifier_data)->map(function ($space) {
            if ($space['type'] === 'volcano') {
                $space['eruptions']++;
            }

            if ($space['type'] !== 'fertile_ashland') {
                return $space;
            }

            foreach ($this->losses(FarmMap::spaceAt($space, $this->farm_time)) as $loss) {
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '🌋',
                    'message' => 'Volcano destroyed '.$loss.'.',
                ];
            }

            return [
                ...$space,
                'field_status' => FarmMap::EMPTY_FIELD,
                'silo_status' => ['level' => null, 'owner_team_id' => null, 'amount' => 0, 'flour' => 0, 'capacity' => 0],
                'trap_status' => ['level' => null, 'owner_team_id' => null, 'status' => null, 'sprung_at' => null],
                'road_exists' => false,
                'walls_exist' => false,
                'mill_exists' => false,
                'watchtower_exists' => false,
            ];
        })->toArray();

        $map->modifier_data = FarmMap::destroyBridgesTouchingAshland($spaces, $this->farm_time);
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
    }

    /**
     * Everything on a space that the volcano is about to destroy.
     */
    protected function losses(array $space): array
    {
        $field = $space['field_status'];
        $silo = $space['silo_status'];
        $trap = $space['trap_status'];

        return collect([
            $field['level'] ? 'a level '.$field['level'].' field with '.$field['quantity'].' grain owned by '.TeamState::load($field['owner_team_id'])->name : null,
            $silo['level'] ? 'a level '.$silo['level'].' silo with '.$silo['amount'].' grain and '.$silo['flour'].' flour owned by '.TeamState::load($silo['owner_team_id'])->name : null,
            $space['road_exists'] ? 'a road' : null,
            $space['mill_exists'] ? 'a mill' : null,
            $space['walls_exist'] ? 'a wall' : null,
            $space['watchtower_exists'] ? 'a watchtower' : null,
            $trap['owner_team_id'] ? 'a trap owned by '.TeamState::load($trap['owner_team_id'])->name : null,
        ])->filter()->all();
    }
}
