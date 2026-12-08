<?php

namespace App\Providers;

use App\Game\GameRegistry;
use App\Game\Support\{GameLock, GameResults, GameStateStore, Presence, TurnTimer, Votes};
use App\Rewards\RewardCatalog;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\{Event, Gate, Log, RateLimiter};
use Laravel\Reverb\Events\ConnectionPruned;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Services communs à tous les jeux (sans état : une instance suffit).
     * Les moteurs de jeu (config/games.php) sont construits par le conteneur via GameRegistry.
     */
    public $singletons = [
        GameRegistry::class   => GameRegistry::class,
        GameStateStore::class => GameStateStore::class,
        GameLock::class       => GameLock::class,
        Presence::class       => Presence::class,
        TurnTimer::class      => TurnTimer::class,
        GameResults::class    => GameResults::class,
        Votes::class          => Votes::class,
        RewardCatalog::class  => RewardCatalog::class, // catalogue lu une fois par requête
    ];

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // API Resources renvoyées telles quelles (pas d'enveloppe { data: … })
        JsonResource::withoutWrapping();

        // Administration (/admin, routes /api/admin/* : middleware can:admin)
        Gate::define('admin', fn (User $user) => $user->is_admin);

        // Limites d'appels par joueur (anti-script) : très au-dessus d'un vrai rythme de jeu
        // (quelques coups par minute), mais un programme qui martèle le serveur reçoit des 429.
        RateLimiter::for('game-actions', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('presence', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Reverb : une connexion websocket qui ne répond plus aux pings est coupée (« pruned »).
        // Reverb le journalise en info, filtré en prod (LOG_LEVEL=warning) : on le remonte en warning
        // pour pouvoir relier un joueur « figé » à une coupure temps réel. Ne tourne que dans le
        // process reverb:start (seul à émettre l'événement).
        Event::listen(ConnectionPruned::class, function (ConnectionPruned $event) {
            $c = $event->connection;
            $user = $c->data('user_id') ?? '?'; // renseigné sur les canaux de présence
            Log::warning("Reverb : connexion {$c->id()} coupée (pong non reçu), joueur {$user}, origine {$c->origin()}");
        });
    }
}
