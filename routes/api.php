<?php

use App\Http\Controllers\GameStatsController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

// Telegram webhook (no auth middleware - uses secret header verification)
Route::post('/telegram/webhook', [TelegramWebhookController::class, 'handle'])
    ->name('telegram.webhook');

// Stats for the companion app (no auth middleware - uses secret header verification)
Route::get('/stats/games-created', [GameStatsController::class, 'gamesCreated'])
    ->name('stats.games-created');

Route::get('/stats/user-activity', [GameStatsController::class, 'userActivity'])
    ->name('stats.user-activity');

// Push subscription management (requires auth)
Route::middleware('auth')->group(function () {
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'subscribe']);
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe']);
});
