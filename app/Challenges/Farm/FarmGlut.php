<?php

namespace App\Challenges\Farm;

class FarmGlut extends FarmRound
{
    const NAME = 'The Glut';

    const DESCRIPTION = 'The merchant pays 4 for grain and 8 for flour at first, and his prices drop to 0 by the end of the round.';

    const STARTING_PRICES = ['grain' => 4, 'flour' => 8];

    public static function key(): string
    {
        return 'farm_glut';
    }

    public function mission(): ?string
    {
        return 'There is too much food around. The merchant started this round paying '.self::STARTING_PRICES['grain'].' points for grain and '.self::STARTING_PRICES['flour'].' for flour, but his prices keep dropping, and they will reach 0 when the round ends.';
    }

    public function merchantPrices(): array
    {
        $time_left = 1 - $this->timeIntoRound();

        // the small nudge stops float rounding from holding back a drop that's due exactly now
        return collect(self::STARTING_PRICES)
            ->map(fn ($price) => (int) ceil($price * $time_left - 0.000001))
            ->filter()
            ->toArray();
    }

    public function merchantPricesDropAt(): ?float
    {
        $flour_price = $this->merchantPrices()['flour'] ?? null;

        // flour drops most often, and grain only ever drops along with it
        return $flour_price === null
            ? null
            : $this->roundNumber() + 1 - ($flour_price - 1) / self::STARTING_PRICES['flour'];
    }
}
