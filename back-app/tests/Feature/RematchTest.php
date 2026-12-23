<?php

// Revanche (« Rejouer ») à la fin d'une partie, commune à tous les jeux, testée sur le Tarot.
// Helpers (makeUsers, setupRoom, as_) : TarotGameFlowTest.php

use App\Enums\RoomStatus;
use App\Game\Events\{GameStarted, LobbyBotsChanged, RematchUpdated};
use App\Models\{Game, Room};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake([RematchUpdated::class, LobbyBotsChanged::class, GameStarted::class]);

    Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ]);
});

/** Partie terminée : $humans joueurs (le 1er hôte) et $bots IA. */
function finishedGame(int $humans, int $bots = 0): array
{
    $users = makeUsers($humans);
    $room = setupRoom($users, false);
    as_($users[0]);
    for ($i = 0; $i < $bots; $i++) {
        test()->postJson("/api/rooms/{$room->id}/bots")->assertCreated();
    }
    $room->update(['status' => RoomStatus::Finished, 'settings' => ['lives' => 7], 'is_public' => true]);

    return [$users, $room->refresh()];
}

it("crée la revanche au premier clic : même jeu, mêmes réglages, mêmes IA, le joueur en est l'hôte", function () {
    [[$a, $b, $c], $room] = finishedGame(3, 2);

    as_($b);
    $res = $this->postJson("/api/rooms/{$room->id}/rematch")->assertOk();
    $rematch = Room::where('code', $res->json('code'))->firstOrFail();

    expect($rematch->id)->not->toBe($room->id)
        ->and($rematch->status)->toBe(RoomStatus::Waiting)
        ->and($rematch->game_id)->toBe($room->game_id)
        ->and($rematch->is_public)->toBeTrue()
        ->and($rematch->gameSettings()['lives'] ?? null)->toBe(7)
        ->and($rematch->isHost($b->id))->toBeTrue()
        ->and($rematch->players()->where('is_bot', true)->pluck('firstname')->all())->toBe(['Awa', 'Kofi'])
        ->and($room->refresh()->rematch_room_id)->toBe($rematch->id)
        // la partie d'origine reste intacte (bilan)
        ->and($room->status)->toBe(RoomStatus::Finished)
        ->and($res->json('rematch'))->toBe(['code' => $rematch->code, 'joined' => 1, 'total' => 3]);
    Event::assertDispatched(RematchUpdated::class, fn ($e) => $e->roomId === $room->id && $e->rematch['joined'] === 1);
});

it("fait rejoindre la même revanche aux suivants, et compte les joueurs de la partie", function () {
    [[$a, $b, $c], $room] = finishedGame(3);

    as_($a);
    $code = $this->postJson("/api/rooms/{$room->id}/rematch")->json('code');
    as_($c);
    $this->postJson("/api/rooms/{$room->id}/rematch")->assertOk()->assertJsonPath('code', $code)->assertJsonPath('rematch.joined', 2);
    // second clic du même joueur : rien ne change
    $this->postJson("/api/rooms/{$room->id}/rematch")->assertOk()->assertJsonPath('rematch.joined', 2);

    $rematch = Room::where('code', $code)->firstOrFail();
    expect($rematch->players()->count())->toBe(2)->and($rematch->isHost($a->id))->toBeTrue();

    as_($b);
    $this->getJson("/api/rooms/{$room->id}/rematch")->assertOk()->assertJsonPath('rematch.joined', 2)->assertJsonPath('rematch.total', 3);
});

it("libère la place d'une IA pour un joueur de la partie quand la revanche est pleine", function () {
    [[$a, $b], $room] = finishedGame(2, 3);

    as_($a);
    $code = $this->postJson("/api/rooms/{$room->id}/rematch")->json('code');
    $rematch = Room::where('code', $code)->firstOrFail();
    // un inconnu prend la dernière place
    as_(makeUsers(1)[0]);
    $this->postJson("/api/rooms/{$code}/join")->assertOk();
    expect($rematch->players()->count())->toBe(5);

    as_($b);
    $this->postJson("/api/rooms/{$room->id}/rematch")->assertOk();
    expect($rematch->players()->count())->toBe(5)
        ->and($rematch->players()->where('user_id', $b->id)->exists())->toBeTrue()
        ->and($rematch->players()->where('is_bot', true)->count())->toBe(2);
    Event::assertDispatched(LobbyBotsChanged::class, fn ($e) => $e->roomId === $rematch->id);
});

it("ouvre une nouvelle revanche quand la précédente est lancée, et remet le bouton à zéro", function () {
    [[$a, $b, $c], $room] = finishedGame(3);

    as_($a);
    $first = $this->postJson("/api/rooms/{$room->id}/rematch")->json('code');
    as_($b);
    $this->postJson("/api/rooms/{$room->id}/rematch");
    as_(makeUsers(1)[0]);
    $this->postJson("/api/rooms/{$first}/join");
    as_($a);
    $firstRoom = Room::where('code', $first)->firstOrFail();
    $this->postJson("/api/rooms/{$firstRoom->id}/start")->assertOk();
    Event::assertDispatched(RematchUpdated::class, fn ($e) => $e->roomId === $room->id && $e->rematch === null);

    $this->getJson("/api/rooms/{$room->id}/rematch")->assertJsonPath('rematch', null);
    as_($c);
    $second = $this->postJson("/api/rooms/{$room->id}/rematch")->json('code');
    expect($second)->not->toBe($first)->and(Room::where('code', $second)->first()->isHost($c->id))->toBeTrue();
});

it("remet le bouton à zéro quand l'hôte ferme le salon de la revanche", function () {
    [[$a, $b], $room] = finishedGame(2);

    as_($a);
    $code = $this->postJson("/api/rooms/{$room->id}/rematch")->json('code');
    $this->deleteJson('/api/rooms/' . Room::where('code', $code)->value('id'))->assertOk();

    Event::assertDispatched(RematchUpdated::class, fn ($e) => $e->roomId === $room->id && $e->rematch === null);
    $this->getJson("/api/rooms/{$room->id}/rematch")->assertJsonPath('rematch', null);
});

it("refuse la revanche d'une partie en cours, ou à qui n'y jouait pas", function () {
    $users = makeUsers(3);
    $room = setupRoom($users, false);

    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/rematch")->assertStatus(409);

    $room->update(['status' => RoomStatus::Finished]);
    as_(makeUsers(1)[0]);
    $this->postJson("/api/rooms/{$room->id}/rematch")->assertForbidden();
    $this->getJson("/api/rooms/{$room->id}/rematch")->assertForbidden();
});
