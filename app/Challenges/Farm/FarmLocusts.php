<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmMap;
use App\States\GameState;

class FarmLocusts extends FarmRound
{
    const NAME = 'The Locusts';

    const DESCRIPTION = 'At the end of the round, every field that touches another field is eaten.';

    public static function key(): string
    {
        return 'farm_locusts';
    }

    public function mission(): ?string
    {
        return 'Locusts are coming. When this round ends, every field that touches another field to its north, east, south, or west will be eaten, no matter who owns them.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $fields = collect($this->mapState($game_state)->modifier_data)
            ->filter(fn ($space) => FarmMap::spaceAt($space, $this->endOfRound($game_state))['field_status']['level'] !== null);

        $eaten = $fields
            ->filter(fn ($space) => $fields->contains(fn ($other) => FarmMap::sideBetween($space, $other) !== null))
            ->map(fn ($space) => FarmMap::label($space));

        $this->updateSpaces($game_state, fn ($space) => $eaten->contains(FarmMap::label($space))
            ? $this->withHistory($game_state, [...$space, 'field_status' => FarmMap::EMPTY_FIELD], '🦗', 'Locusts ate the field.')
            : $space);
    }
}
