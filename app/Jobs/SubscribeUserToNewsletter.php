<?php

namespace App\Jobs;

use App\Services\CatacombianNewsletterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SubscribeUserToNewsletter implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Seconds to wait after each failed try, up to a day in all */
    public const RETRY_AFTER = [60, 600, 3600, 21600, 57600];

    public int $tries = 6;

    public function __construct(
        public string $email,
        public ?string $name = null,
    ) {}

    public function handle(CatacombianNewsletterService $newsletter): void
    {
        if (! $newsletter->isConfigured() || $newsletter->subscribe($this->email, $this->name)) {
            return;
        }

        $delay = self::RETRY_AFTER[$this->attempts() - 1] ?? null;

        $delay
            ? $this->release($delay)
            : $this->fail('Catacombian did not accept the newsletter signup.');
    }
}
