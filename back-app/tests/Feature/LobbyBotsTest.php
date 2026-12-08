<?php

// IA ajoutées par l'hôte dans le lobby (App\Game\Support\Bots), testées sur le Tarot.
// Helpers (makeUsers, setupRoom, as_, state, orderedPlayers, dealAll, expireTurn) : TarotGameFlowTest.php

use App\Game\Events\{HostChanged, LobbyBotsChanged, PlayerKicked};
use App\Game\Support\Presence;
use App\Games\TarotAfricain\Events\{AllPlayersAnnounced, CardPlayed, CardsDealt, DealerSet, RoundScored, TrickResolved};
use App\Models\{Game, Room, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake([HostChanged::class, LobbyBotsChanged::class, PlayerKicked::class, DealerSet::class, CardsDealt::class, AllPlayersAnnounced::class, CardPlayed::class, TrickResolved::class, RoundScored::class]);

    Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ]);
});

function lobbyWithHost(): array
{
    $host = makeUsers(1)[0];

    return [$host, setupRoom([$host], false)];
}

it("ajoute des IA à la suite des joueurs, sous des prénoms différents, et prévient le salon", function () {
    [$host, $room] = lobbyWithHost();

    as_($host);
    $this->postJson("/api/rooms/{$room->id}/bots")->assertCreated()->assertJsonCount(1, 'bots');
    $res = $this->postJson("/api/rooms/{$room->id}/bots")->assertCreated();

    expect(array_column($res->json('bots'), 'firstname'))->toBe(['Awa', 'Kofi']);
    $players = orderedPlayers($room);
    expect(array_map(fn ($u) => $u->pivot->position, $players))->toBe([0, 1, 2])
        ->and($players[1]->is_bot)->toBeTrue()
        ->and($players[1]->is_guest)->toBeTrue();
    Event::assertDispatched(LobbyBotsChanged::class, fn ($e) => $e->roomId === $room->id && count($e->bots) === 2);

    // les comptes IA sont réutilisés d'un salon à l'autre
    [$other, $room2] = lobbyWithHost();
    as_($other);
    $this->postJson("/api/rooms/{$room2->id}/bots")->assertCreated();
    expect(User::where('is_bot', true)->count())->toBe(2);
});

it("réserve l'ajout et le retrait d'IA à l'hôte, avant le lancement, dans la limite des places", function () {
    [$host, $room] = lobbyWithHost();
    $guest = makeUsers(1)[0];
    as_($guest);
    $this->postJson("/api/rooms/{$room->code}/join")->assertOk();

    $this->postJson("/api/rooms/{$room->id}/bots")->assertForbidden();

    as_($host);
    foreach (range(1, 3) as $_) {
        $this->postJson("/api/rooms/{$room->id}/bots")->assertCreated();
    }
    // 5 / 5 : plus de place, ni pour une IA ni pour un humain
    $this->postJson("/api/rooms/{$room->id}/bots")->assertStatus(409);
    as_(makeUsers(1)[0]);
    $this->postJson("/api/rooms/{$room->code}/join")->assertStatus(409);

    as_($host);
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/bots")->assertStatus(409);
});

it("retire une IA et resserre les places ; refuse de retirer un humain", function () {
    [$host, $room] = lobbyWithHost();
    as_($host);
    $this->postJson("/api/rooms/{$room->id}/bots");
    $this->postJson("/api/rooms/{$room->id}/bots");
    [, $awa, $kofi] = orderedPlayers($room);

    $this->deleteJson("/api/rooms/{$room->id}/bots/{$host->id}")->assertNotFound();
    $this->deleteJson("/api/rooms/{$room->id}/bots/{$awa->id}")->assertOk()
        ->assertJsonPath('bots.0.firstname', 'Kofi');

    $players = orderedPlayers($room);
    expect(array_map(fn ($u) => [$u->id, $u->pivot->position], $players))->toBe([[$host->id, 0], [$kofi->id, 1]]);

    // un humain qui arrive prend la place suivante
    $p = makeUsers(1)[0];
    as_($p);
    $this->postJson("/api/rooms/{$room->code}/join")->assertOk();
    expect(orderedPlayers($room)[2]->id)->toBe($p->id);
});

it("fait jouer les IA au lancement, avec 2 à 7 s de réflexion par tour", function () {
    [$host, $room] = lobbyWithHost();
    as_($host);
    $this->postJson("/api/rooms/{$room->id}/bots");
    $this->postJson("/api/rooms/{$room->id}/bots");
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();

    $bots = User::where('is_bot', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
    foreach ($bots as $id) {
        expect(app(Presence::class)->isAutoplay($room->id, $id))->toBeTrue();
    }

    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, [$host]);

    // la 1re manche (1 carte chacun) se joue jusqu'au bout : l'hôte agit, les IA jouent seules
    $botTurns = 0;
    $guard    = 0;
    while (in_array(state($room)['phase'] ?? null, ['announcing', 'playing', 'excuse'], true)) {
        expect(++$guard)->toBeLessThan(50);
        $s   = state($room);
        $cur = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;

        if (in_array($cur, $bots, true)) {
            expect($s['turnDeadline'] - $s['turnStartsAt'])->toBeGreaterThanOrEqual(2000)->toBeLessThanOrEqual(7000);
            expireTurn($room);
            $botTurns++;
            continue;
        }

        as_($host);
        if ($s['phase'] === 'announcing') {
            $isLast = count($s['announcements']) === 2;
            $count  = $isLast && $s['cardsPerPlayer'] - array_sum($s['announcements']) === 0 ? 1 : 0;
            $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => $count])->assertOk();
        } elseif ($s['phase'] === 'excuse') {
            $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 0])->assertOk();
        } else {
            $card = $s['hands'][$cur][0];
            $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
                'card_id' => $card['id'], 'excuse_value' => $card['value'] === null ? 0 : null,
            ])->assertOk();
        }
    }

    expect($botTurns)->toBeGreaterThanOrEqual(4); // 2 IA × (annonce + carte)
    Event::assertDispatched(RoundScored::class);
});

it("ne fait voter que les humains, même si l'IA n'est plus marquée absente", function () {
    $users = makeUsers(2);
    $room  = setupRoom($users, false);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/bots");
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    // marque « absente / IA » perdue (cache expiré) : l'IA ne doit toujours pas voter
    \Illuminate\Support\Facades\Cache::forget("room:{$room->id}:away");
    \Illuminate\Support\Facades\Cache::forget("room:{$room->id}:autoplay");

    $vote = $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertOk()->json('vote');
    $bot  = User::where('is_bot', true)->sole();

    expect($vote['voters'])->toEqualCanonicalizing([(string) $users[0]->id, (string) $users[1]->id])
        ->and($vote['needed'])->toBe(2)
        ->and($vote['voters'])->not->toContain((string) $bot->id);
});

it("laisse l'hôte expulser un humain du lobby (places resserrées), pas lui-même ni avant/après", function () {
    [$host, $room] = lobbyWithHost();
    [$a, $b] = makeUsers(2);
    foreach ([$a, $b] as $u) {
        as_($u);
        $this->postJson("/api/rooms/{$room->code}/join")->assertOk();
    }

    $this->deleteJson("/api/rooms/{$room->id}/players/{$host->id}")->assertForbidden(); // pas l'hôte

    as_($host);
    $this->deleteJson("/api/rooms/{$room->id}/players/{$host->id}")->assertStatus(422);
    $this->deleteJson("/api/rooms/{$room->id}/players/{$a->id}")->assertOk();
    $this->deleteJson("/api/rooms/{$room->id}/players/{$a->id}")->assertNotFound();

    expect(array_map(fn ($u) => [$u->id, $u->pivot->position], orderedPlayers($room)))
        ->toBe([[$host->id, 0], [$b->id, 1]]);
    Event::assertDispatched(PlayerKicked::class, fn ($e) => $e->roomId === $room->id && $e->userId === $a->id);
});

it("passe l'hôte au joueur à sa gauche (suivant dans l'ordre de jeu) quand il abandonne, en sautant les IA", function () {
    [$host, $room] = lobbyWithHost();
    as_($host);
    $this->postJson("/api/rooms/{$room->id}/bots");          // place 1 : IA
    $next = makeUsers(1)[0];
    as_($next);
    $this->postJson("/api/rooms/{$room->code}/join")->assertOk(); // place 2 : humain
    as_($host);
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();

    expect($room->fresh()->isHost($next->id))->toBeTrue()
        ->and($room->fresh()->isHost($host->id))->toBeFalse();
    Event::assertDispatched(HostChanged::class, fn ($e) => $e->roomId === $room->id && $e->hostId === (string) $next->id);

    // le nouvel hôte peut mettre en pause (pas pendant la distribution)
    dealAll($room, [$next]);
    as_($next);
    $this->postJson("/api/rooms/{$room->id}/pause")->assertOk();
});
