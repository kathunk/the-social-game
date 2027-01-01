<?php

namespace App\Challenges\Farm;

use App\Challenges\BaseChallengeClass;
use App\Models\Player;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;

class FarmRound extends BaseChallengeClass
{
    const NAME = 'Farm round';

    const DESCRIPTION = 'description';

    const TYPE = 'team';

    public static function key(): string
    {
        return 'farm_round';
    }

    public function isInvalidForTemplate(
        array $challenge_keys,
        array $modifier_keys,
        string $type,
        array $team_names
    ) {
        if (! in_array(FarmMap::key(), $modifier_keys)) {
            return 'Farm map modifier is required to run this challenge';
        }

        return false;
    }

    public function dataArrayForState(): array
    {
        return [];
    }

    public function frontendComponent(Player $player): array
    {
        if (! $player->team_id) {
            return [];
        }

        $is_final_round = $this->challenge->round_number === $this->challenge->game->challenges->count();

        $actions = $this->actionsModifier($player);

        return $this->form()->title('Round '.$this->challenge->round_number)
            ->when(! $is_final_round, fn ($form) => $form->subtitle('You will gain '.$actions['actions_gained_per_round'].' actions over the course of this round, but you can only hold up to '.$actions['action_limit'].' at a time.'))
            ->when($is_final_round, fn ($form) => $form->subtitle('This is the final round. Good luck.'))
            ->divider()
            ->title('📜 Town notice')
            ->subtitle($this->isInTown($player)
                ? $this->mission() ?? 'Nothing special is going on this round.'
                : 'Visit town to find out what is going on this round.')
            ->build();
    }

    /**
     * What makes this round special. Players can only read it while they are in town.
     */
    public function mission(): ?string
    {
        return null;
    }

    /**
     * Points for each good the merchant buys this round. A good that isn't listed can't be sold.
     */
    public function merchantPrices(): array
    {
        return FarmActions::POINTS;
    }

    public function isInTown(Player $player): bool
    {
        $space = $this->challenge->game->modifiers->firstWhere('class_key', FarmMap::key())->handler()->playerSpace($player);

        return ($space['type'] ?? null) === 'town';
    }

    public function actionsModifier(Player $player): array
    {
        $mod = $this->challenge->game->modifiers->firstWhere('class_key', FarmActions::key());

        return $mod->modifier_data[$player->id];
    }
}
