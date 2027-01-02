<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Invite links point at the game itself: show guests what they were invited to
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->routeIs('game-dashboard') => route('pre-game-lobby', $request->route()->originalParameter('game')),
            $request->routeIs('play') => route('register', ['play' => $request->route('slug')]),
            default => route('login'),
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
