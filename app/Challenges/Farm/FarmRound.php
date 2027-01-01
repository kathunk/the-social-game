<?php

namespace App\Challenges\Farm;

use App\Challenges\BaseChallengeClass;
use App\Challenges\Support\Farm\FarmClock;
use App\Challenges\Support\Farm\ResolvesFarmMissions;
use App\Events\Farm\PlayerBoughtNewsInFarm;
use App\Models\Player;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\States\PlayerState;
use Illuminate\Support\Collection;

class FarmRound extends BaseChallengeClass
{
    use ResolvesFarmMissions;

    const NAME = 'Farm round';

    const DESCRIPTION = 'description';

    const TYPE = 'team';

    // what the crier's companion charges to tell a player about the round
    const NEWS_PRICE = ['grain' => 4, 'flour' => 2];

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
        $missing = collect([FarmMap::class, FarmActions::class, FarmSkills::class, FarmTeams::class])
            ->reject(fn ($modifier) => in_array($modifier::key(), $modifier_keys));

        return $missing->isEmpty()
            ? false
            : $missing->map(fn ($modifier) => $modifier::NAME)->join(', ', ' and ').' required to run '.static::NAME;
    }

    public function dataArrayForState(): array
    {
        $spaces = collect($this->mapState($this->challenge->game->state())->modifier_data);
        $crier_space = $spaces->reject(fn ($space) => $space['type'] === 'town')->random();

        return [
            'crier_space' => FarmMap::label($crier_space),
            'crier_hint' => collect(['column '.chr(65 + $crier_space['x-index']), 'row '.($crier_space['y-index'] + 1)])->random(),
            'informed_player_ids' => [],
            ...$this->missionData($spaces->reject(fn ($space) => $space === $crier_space)),
        ];
    }

    /**
     * Anything a mission needs to pick at the start of the round, such as a random space.
     * It gets every space except the crier's.
     */
    public function missionData(Collection $spaces): array
    {
        return [];
    }

    protected function data(string $key): mixed
    {
        return ($this->challenge ?? $this->challenge_state)->challenge_data[$key];
    }

    /**
     * Players have to find out about the mission from the crier.
     */
    public function notificationName(): string
    {
        return 'Round '.$this->challenge->round_number;
    }

    /**
     * The card only shows how long the round has left. Players find out the rest from the crier and his companion.
     */
    public function frontendComponent(Player $player): array
    {
        return $player->team_id ? $this->form()->build() : [];
    }

    /**
     * What the town crier or his companion says to a player who is on their space.
     */
    public function newsFor(Player $player): ?array
    {
        $npc = $this->playerSpace($player)['npc'] ?? null;
        $has_paid = in_array($player->id, $this->challenge->challenge_data['informed_player_ids']);

        if ($npc === 'crier') {
            return ['image' => 'leader-gray', 'speaker' => 'The town crier', 'text' => 'Hear ye! '.$this->news(), 'countdown' => $this->newsCountdown(), 'offers' => []];
        }

        if ($npc !== 'gossip') {
            return null;
        }

        if ($has_paid) {
            return ['image' => 'player-gray', 'speaker' => 'The crier\'s companion', 'text' => 'As I told you: '.$this->news(), 'countdown' => $this->newsCountdown(), 'offers' => []];
        }

        $actions = $this->actionsModifier($player);

        return [
            'image' => 'player-gray',
            'speaker' => 'The crier\'s companion',
            'text' => 'Something special is going on this round, and I\'ll tell you what it is for '.$this->newsPriceDescription().'. Or find my friend the town crier, who tells everyone for free. He is somewhere in '.$this->challenge->challenge_data['crier_hint'].'.',
            'countdown' => null,
            'offers' => collect(self::NEWS_PRICE)
                ->filter(fn ($price, $good) => $actions[$good] >= $price)
                ->map(fn ($price, $good) => ['action' => 'buyNewsWith'.ucfirst($good), 'label' => 'Pay '.$price.' '.$good, 'image' => $good === 'grain' ? 'field-ripe' : 'mill'])
                ->values()
                ->all(),
        ];
    }

    /**
     * What makes this round special. Players only learn it from the town crier or his companion.
     */
    public function mission(): ?string
    {
        return null;
    }

    /**
     * A moment to count down to along with the news, with its label and farm time.
     */
    public function newsMoment(): ?array
    {
        return null;
    }

    protected function newsCountdown(): ?array
    {
        $news_moment = $this->newsMoment();

        if ($news_moment === null) {
            return null;
        }

        return $this->form()
            ->farmCountdown($news_moment['label'], FarmClock::momentOf($this->challenge->game->state(), $news_moment['moment']), 'Not before the game ends', show_time: true)
            ->build()['elements'][0];
    }

    protected function news(): string
    {
        return $this->mission() ?? 'Nothing special is going on this round.';
    }

    protected function newsPriceDescription(): string
    {
        return self::NEWS_PRICE['grain'].' grain or '.self::NEWS_PRICE['flour'].' flour';
    }

    public function buyNewsWithGrain(Player $player, array $params)
    {
        $this->buyNews($player, 'grain');
    }

    public function buyNewsWithFlour(Player $player, array $params)
    {
        $this->buyNews($player, 'flour');
    }

    protected function buyNews(Player $player, string $good)
    {
        PlayerBoughtNewsInFarm::fire(
            player_id: $player->id,
            game_id: $player->game_id,
            challenge_id: $this->challenge->id,
            modifier_id: $this->challenge->game->modifiers->firstWhere('class_key', FarmActions::key())->id,
            good: $good,
        );
    }

    /**
     * Points for each good the merchant buys this round. A good that isn't listed can't be sold.
     */
    public function merchantPrices(): array
    {
        return FarmActions::POINTS;
    }

    /**
     * When the merchant's prices will next drop, in farm time, if they are going to this round.
     */
    public function merchantPricesDropAt(): ?float
    {
        return null;
    }

    public function riverIsDry(): bool
    {
        return false;
    }

    public function anyoneCanHarvest(): bool
    {
        return false;
    }

    /**
     * How much grain the professor charges to reset a player's skills.
     */
    public function skillResetCost(): int
    {
        return 20;
    }

    public function canJoinTeam(int $player_id, int $team_id): bool
    {
        return true;
    }

    // These run while an event is being applied, so missions can change state in them.

    public function onGoodsSold(int $team_id, string $good, int $amount): void
    {
        // Optional override
    }

    public function onPickpocketed(int $team_id, int $grain, int $flour): void
    {
        // Optional override
    }

    public function onPlayerRecruited(PlayerState $player, int $team_id): void
    {
        // Optional override
    }

    protected function addToTally(string $key, int $team_id, int $amount): void
    {
        $this->challenge_state->challenge_data[$key][$team_id] = ($this->challenge_state->challenge_data[$key][$team_id] ?? 0) + $amount;
    }

    protected function roundNumber(): int
    {
        return ($this->challenge ?? $this->challenge_state)->round_number;
    }

    /**
     * How much of this round has passed, from 0 to 1.
     */
    protected function timeIntoRound(): float
    {
        $game = $this->challenge ? $this->challenge->game->state() : $this->challenge_state->game();

        return min(1, max(0, FarmClock::now($game) - $this->roundNumber()));
    }

    public function playerSpace(Player $player): ?array
    {
        return $this->challenge->game->modifiers->firstWhere('class_key', FarmMap::key())->handler()->playerSpace($player);
    }

    public function actionsModifier(Player $player): array
    {
        $mod = $this->challenge->game->modifiers->firstWhere('class_key', FarmActions::key());

        return $mod->modifier_data[$player->id];
    }
}
