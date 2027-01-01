<?php

use App\Http\Controllers\DebugGameController;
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

// Read-only game data for debugging live games (no auth middleware - uses secret header verification)
Route::middleware('throttle:120,1')->prefix('debug')->controller(DebugGameController::class)->group(function () {
    Route::get('/games', 'games')->name('debug.games');
    Route::get('/games/{game}', 'game')->whereNumber('game')->name('debug.game');
    Route::get('/games/{game}/events', 'events')->whereNumber('game')->name('debug.events');
    Route::get('/games/{game}/snapshots', 'snapshots')->whereNumber('game')->name('debug.snapshots');
    Route::get('/failed-jobs', 'failedJobs')->name('debug.failed-jobs');
});

// Push subscription management (requires auth)
Route::middleware('auth')->group(function () {
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'subscribe']);
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe']);
});
