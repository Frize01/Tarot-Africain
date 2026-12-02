<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        // ⚠ un seul appel : alias() remplace les alias déclarés avant au lieu de s'y ajouter
        $middleware->alias([
            // Routes d'un jeu : la room doit être une partie de ce jeu (cf. routes/games/*.php)
            'room.game' => \App\Game\Http\EnsureRoomGame::class,
            // Administration : réservée aux utilisateurs admin (users.is_admin)
            'admin'     => \App\Http\Middleware\EnsureAdmin::class,
        ]);

        // Pas de page « login » côté Laravel (c'est le front Vue qui l'affiche) :
        // un invité non connecté sur l'API reçoit un 401 JSON au lieu d'une redirection
        // vers route('login'), qui n'existe pas (→ erreur 500 « Route [login] not defined »).
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*', 'broadcasting/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
