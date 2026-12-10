<?php

// Les joueurs d'une room ne doivent jamais sortir de l'API avec leurs champs sensibles
// (email, is_admin, gold). Vaut pour la liste PUBLIQUE des salons et pour le lobby.
// Helpers (makeUsers, setupRoom, as_) : TarotGameFlowTest.php

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ]);
});

it("n'expose pas email / is_admin / gold sur la liste publique des salons", function () {
    $host = makeUsers(1)[0];
    $host->update(['is_admin' => true, 'gold' => 999]); // pire cas : un admin dans un salon public
    $room = setupRoom([$host], false);

    as_($host);
    $this->postJson("/api/rooms/{$room->id}/open-room")->assertOk();

    $res  = $this->getJson("/api/games/tarot_africain/rooms")->assertOk();
    $body = $res->getContent();

    expect($body)->toContain($host->firstname)      // le salon et son hôte apparaissent bien
        ->and($body)->not->toContain($host->email)   // mais sans email
        ->and($body)->not->toContain('is_admin')
        ->and($body)->not->toContain('"gold"')
        ->and($body)->not->toContain('remember_token');
});

it("n'expose pas l'email des autres joueurs dans la réponse du lobby (join)", function () {
    $users = makeUsers(2);
    $room  = setupRoom([$users[0]], false);

    as_($users[1]);
    $res  = $this->postJson("/api/rooms/{$room->code}/join")->assertOk();
    $body = $res->getContent();

    expect($body)->not->toContain($users[0]->email)
        ->and($body)->not->toContain($users[1]->email)
        ->and($body)->not->toContain('is_admin')
        ->and($body)->toContain($users[0]->firstname); // l'hôte est bien listé
});

it("expose un salon précis (par id) sans champ sensible", function () {
    $host = makeUsers(1)[0];
    $host->update(['is_admin' => true]);
    $room = setupRoom([$host], false);

    $res  = $this->getJson("/api/games/tarot_africain/rooms/{$room->id}")->assertOk();
    expect($res->getContent())->not->toContain($host->email)
        ->and($res->getContent())->not->toContain('is_admin');
});
