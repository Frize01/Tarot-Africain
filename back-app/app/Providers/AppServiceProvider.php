<?php

namespace App\Providers;

use App\Game\GameRegistry;
use App\Game\Support\{GameLock, GameResults, GameStateStore, Presence, TurnTimer, Votes};
use App\Rewards\RewardCatalog;
use App\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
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
    }
}
