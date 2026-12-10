<?php

// Filet « manche suivante » (NextRoundTimeout → nextRound auto) : si la room a été supprimée
// (plus personne de connecté → rooms:prune-empty) avant que le timeout ne se déclenche, le job
// ne doit pas planter. Régression de l'incident prod du 10 déc. 2026 (ModelNotFoundException).
// Helpers (makeUsers, setupRoom, as_) : TarotGameFlowTest.php

use App\Games\TarotAfricain\TarotAfricainEngine;
use App\Games\TarotAfricain\Jobs\NextRoundTimeout;
use App\Game\Support\GameStateStore;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ]);
});

it("ne plante pas quand la room a disparu avant le filet auto de manche suivante", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, false);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    // On force un état « fin de manche » dont l'échéance est dépassée (le filet doit agir).
    $store = app(GameStateStore::class);
    $state = $store->get($room->id);
    $state['phase']       = 'scoring';
    $state['nextRoundAt'] = 1; // dans le passé
    $store->persist($room->id, $state);
    $round  = $state['round'];
    $roomId = $room->id;

    // La room est supprimée (prune-empty) mais l'état de jeu n'est pas encore nettoyé.
    $room->players()->detach();
    $room->delete();
    expect($store->exists($roomId))->toBeTrue();

    // Avant le correctif : ModelNotFoundException → job FAIL. Après : retour silencieux.
    (new NextRoundTimeout($roomId, $round))->handle(app(TarotAfricainEngine::class));

    expect(true)->toBeTrue(); // aucune exception levée
});
