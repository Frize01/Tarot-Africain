<?php

// Réconciliation serveur du routage lobby↔table (RoomController::location) : la source de vérité
// qui route un joueur, même si l'event WebSocket GameStarted a été manqué (PWA en arrière-plan…).
// Helpers (makeUsers, setupRoom, as_) : TarotGameFlowTest.php

use App\Enums\RoomStatus;
use App\Models\{Game, Room};
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ]);
});

function roomLocation(Room $room): array
{
    return test()->getJson("/api/rooms/{$room->code}/location")->assertOk()->json();
}

it("renvoie 'lobby' à un membre tant que le salon attend", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, false);

    as_($users[1]); // un joueur non-hôte
    expect(roomLocation($room)['location'])->toBe('lobby');
});

it("renvoie 'game' à un membre dès que la partie est lancée — y compris s'il a manqué GameStarted", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, false);

    // l'hôte lance ; on NE simule PAS la réception de l'event côté invité
    as_($users[0]);
    test()->postJson("/api/rooms/{$room->id}/start")->assertOk();

    // l'invité (PWA revenue au premier plan) interroge le serveur et apprend qu'il doit aller en jeu
    as_($users[2]);
    $res = roomLocation($room);
    expect($res['location'])->toBe('game')
        ->and($res['status'])->toBe('starting');
});

it("renvoie 'finished' quand la partie est terminée", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, false);
    $room->update(['status' => RoomStatus::Finished]);

    as_($users[1]);
    expect(roomLocation($room)['location'])->toBe('finished');
});

it("renvoie 'not_member' à quelqu'un qui n'est pas dans le salon", function () {
    $room      = setupRoom(makeUsers(3), false);
    $outsider  = makeUsers(1)[0];

    as_($outsider);
    expect(roomLocation($room)['location'])->toBe('not_member');
});

it("renvoie 'gone' quand le salon n'existe plus (hôte l'a fermé)", function () {
    $user = makeUsers(1)[0];
    as_($user);

    $res = test()->getJson("/api/rooms/ZZZ999/location")->assertOk()->json();
    expect($res['location'])->toBe('gone')
        ->and($res['status'])->toBeNull();
});

it("exige d'être authentifié", function () {
    // room créée sans helper d'auth : aucun utilisateur n'« agit », la requête doit être rejetée
    $game = Game::where('slug', 'tarot_africain')->firstOrFail();
    $room = Room::create([
        'code' => 'ABC123', 'status' => RoomStatus::Waiting, 'game_id' => $game->id, 'is_public' => false,
    ]);
    test()->getJson("/api/rooms/{$room->code}/location")->assertUnauthorized();
});
