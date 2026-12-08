<?php

// Chronomètre de jeu (App\Game\Support\PlayTime) et pièces gagnées en fin de partie (App\Gold\PlayGold).
// Helpers (makeUsers, as_, setupRoom, dealAll, state, orderedPlayers, expireTurn) : TarotGameFlowTest.php

use App\Game\Support\PlayTime;
use App\Gold\{GoldWallet, PlayGold};
use App\Models\{Game, GoldTransaction, Room};
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $GLOBALS['gameId'] = Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ])->id;
});

/** Partie à 3 lancée (chronomètres en marche). */
function playRoom(array $users): Room
{
    $room = setupRoom($users);
    as_($users[0]);
    test()->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    return $room;
}

function playRow(Room $room, $user): object
{
    return DB::table('room_player')->where('room_id', $room->id)->where('user_id', $user->id)->first();
}

/** Secondes jouées, chronomètre en marche compris. */
function playedSeconds(Room $room, $user): int
{
    $row = playRow($room, $user);
    $running = $row->play_started_at ? (int) \Illuminate\Support\Carbon::parse($row->play_started_at)->diffInSeconds(now()) : 0;

    return $row->play_seconds + $running;
}

it('démarre le chronomètre au lancement de la partie', function () {
    $users = makeUsers(3);
    $room  = playRoom($users);

    foreach ($users as $u) {
        expect(playRow($room, $u)->play_started_at)->not->toBeNull();
    }
    $this->travel(7)->minutes();
    expect(playedSeconds($room, $users[1]))->toBe(420);
});

it("arrête le chronomètre pendant l'absence et le reprend au retour", function () {
    $users = makeUsers(3);
    $room  = playRoom($users);

    $this->travel(5)->minutes();
    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();
    $this->travel(10)->minutes();                     // absent : ne compte pas
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => false])->assertOk();
    $this->travel(5)->minutes();

    expect(playedSeconds($room, $users[1]))->toBe(600)  // 5 + 5 min
        ->and(playedSeconds($room, $users[0]))->toBe(1200);
});

it('arrête tous les chronomètres pendant la pause', function () {
    $users = makeUsers(3);
    $room  = playRoom($users);

    dealAll($room, $users);                           // (pas de pause pendant la distribution)
    $this->travel(4)->minutes();
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/pause")->assertOk();
    $this->travel(30)->minutes();
    $this->postJson("/api/rooms/{$room->id}/resume")->assertOk();
    $this->travel(2)->minutes();

    foreach ($users as $u) {
        expect(playedSeconds($room, $u))->toBe(360);
    }
});

it("ne relance pas le chronomètre d'un joueur revenu pendant la pause", function () {
    $users = makeUsers(3);
    $room  = playRoom($users);
    dealAll($room, $users);

    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/pause")->assertOk();
    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => false])->assertOk();

    expect(playRow($room, $users[1])->play_started_at)->toBeNull();
});

it("considère parti un joueur dont l'IA joue 2 tours d'affilée, depuis le 1er de ces tours", function () {
    $users = makeUsers(3);
    $room  = playRoom($users);
    dealAll($room, $users);

    $first = (string) orderedPlayers($room)[state($room)['currentPlayerIndex']]->id;
    $user  = collect($users)->first(fn ($u) => (string) $u->id === $first);

    // l'IA annonce pour les 3 joueurs, puis rejoue le 1er (2e tour d'affilée pour lui)
    expireTurn($room);
    expect(playRow($room, $user)->play_started_at)->not->toBeNull(); // un seul tour : il est peut-être juste lent
    expireTurn($room);
    expireTurn($room);
    expireTurn($room);

    $row = playRow($room, $user);
    expect($row->play_started_at)->toBeNull()
        ->and($row->play_auto_turns)->toBe(2)
        // le temps compté s'arrête au début de son 1er tour joué par l'IA
        ->and($row->play_seconds)->toBeLessThanOrEqual(2);
});

it("remet le compteur de tours IA à zéro quand le joueur rejoue lui-même", function () {
    $users = makeUsers(3);
    $room  = playRoom($users);
    dealAll($room, $users);

    $byId  = collect($users)->keyBy(fn ($u) => (string) $u->id)->all();
    $first = (string) orderedPlayers($room)[state($room)['currentPlayerIndex']]->id;

    expireTurn($room);                                  // l'IA annonce pour lui
    expect(playRow($room, $byId[$first])->play_auto_turns)->toBe(1);
    expireTurn($room);
    expireTurn($room);                                  // annonces finies : c'est à lui de jouer
    $s = state($room);
    expect((string) orderedPlayers($room)[$s['currentPlayerIndex']]->id)->toBe($first);
    as_($byId[$first]);
    $card = $s['hands'][$first][0];
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
        'card_id' => $card['id'], 'excuse_value' => $card['value'] === null ? 0 : null,
    ])->assertOk();

    $row = playRow($room, $byId[$first]);
    expect($row->play_auto_turns)->toBe(0)
        ->and($row->play_started_at)->not->toBeNull();
});

it("arrête pour de bon le chronomètre à l'abandon, en gardant le temps joué", function () {
    $users = makeUsers(3);
    $room  = playRoom($users);

    $this->travel(8)->minutes();
    as_($users[2]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => false])->assertStatus(409);
    $this->travel(8)->minutes();

    $row = playRow($room, $users[2]);
    expect($row->play_seconds)->toBe(480)
        ->and($row->play_started_at)->toBeNull()
        ->and($row->play_closed_at)->not->toBeNull();
});

it('crédite les pièces en fin de partie, départs compris', function () {
    $users = makeUsers(3);
    $room  = playRoom($users);

    // entre deux manches (avant la distribution), un abandon élimine tout de suite
    $this->travel(12)->minutes();
    as_($users[2]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();
    $this->travel(3)->minutes();
    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();  // il ne reste qu'un joueur : fin

    expect($room->fresh()->status->value)->toBe('finished')
        ->and($users[0]->fresh()->gold)->toBe(15 + GoldWallet::DAILY_BONUS)
        ->and($users[1]->fresh()->gold)->toBe(15 + GoldWallet::DAILY_BONUS)
        ->and($users[2]->fresh()->gold)->toBe(12 + GoldWallet::DAILY_BONUS)
        ->and(GoldTransaction::where('room_id', $room->id)->where('reason', 'playtime')->count())->toBe(3);
});

/** Pose directement les secondes jouées (chronomètres arrêtés) puis attribue les pièces. */
function awardWith(Room $room, array $secondsByUser): array
{
    foreach ($secondsByUser as $id => $s) {
        DB::table('room_player')->where('room_id', $room->id)->where('user_id', $id)
            ->update(['play_seconds' => $s, 'play_started_at' => null]);
    }

    return app(PlayGold::class)->award($room->id);
}

it('donne 1 pièce par minute avec un autre humain, 0,5 seul contre les IA', function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, false);

    $out = awardWith($room, [$users[0]->id => 30 * 60 + 59, $users[1]->id => 20 * 60, $users[2]->id => 0]);
    expect($out[(string) $users[0]->id])->toBe(['minutes' => 30, 'coins' => 30, 'bonus' => true])
        ->and($out[(string) $users[1]->id])->toBe(['minutes' => 20, 'coins' => 20, 'bonus' => true])
        ->and($out)->not->toHaveKey((string) $users[2]->id);

    // seul humain (les autres n'ont pas joué une minute) : moitié, arrondie en dessous
    $solo = setupRoom(makeUsers(3), false);
    $p    = $solo->players()->orderBy('position')->get();
    $out  = awardWith($solo, [$p[0]->id => 25 * 60, $p[1]->id => 59, $p[2]->id => 0]);
    expect($out[(string) $p[0]->id]['coins'])->toBe(12);
});

it("ne donne le bonus du jour qu'après 5 minutes de jeu", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, false);

    $out = awardWith($room, [$users[0]->id => 4 * 60 + 59, $users[1]->id => 5 * 60]);
    expect($out[(string) $users[0]->id]['bonus'])->toBeFalse()
        ->and($out[(string) $users[1]->id]['bonus'])->toBeTrue()
        ->and($users[0]->fresh()->gold)->toBe(4)
        ->and($users[1]->fresh()->gold)->toBe(5 + GoldWallet::DAILY_BONUS);
});

it('applique le plafond du jour aux pièces de fin de partie, bonus en plus', function () {
    $users = makeUsers(3);
    app(GoldWallet::class)->earnPlaytime($users[0], 110, setupRoom(makeUsers(3), false)->id);

    $room = setupRoom($users, false);
    $out  = awardWith($room, [$users[0]->id => 40 * 60, $users[1]->id => 40 * 60]);
    expect($out[(string) $users[0]->id])->toBe(['minutes' => 40, 'coins' => 10, 'bonus' => true])
        ->and($users[0]->fresh()->gold)->toBe(110 + 10 + GoldWallet::DAILY_BONUS);
});

it('crédite le temps joué avant de supprimer une partie abandonnée par tous', function () {
    $users = makeUsers(3);
    $room  = playRoom($users);
    dealAll($room, $users);

    $this->travel(10)->minutes();
    foreach ($users as $u) {                          // tout le monde s'en va
        as_($u);
        $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();
    }

    config(['broadcasting.default' => 'reverb']);
    Illuminate\Support\Facades\Broadcast::shouldReceive('connection->getPusher->get')->andReturn(['channels' => []]);
    $this->travel(3)->minutes();
    $this->artisan('rooms:prune-empty')->assertSuccessful();
    $this->travel(3)->minutes();
    $this->artisan('rooms:prune-empty')->assertSuccessful();

    expect(Room::find($room->id))->toBeNull();
    foreach ($users as $u) {
        expect($u->fresh()->gold)->toBe(10 + GoldWallet::DAILY_BONUS);
    }
});

it('limite les appels de jeu et de présence par joueur', function () {
    $users = makeUsers(3);
    $room  = playRoom($users);

    as_($users[1]);
    for ($i = 0; $i < 60; $i++) {
        $this->postJson("/api/rooms/{$room->id}/presence", ['away' => $i % 2 === 0])->assertOk();
    }
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertStatus(429);

    // un autre joueur n'est pas concerné, et la limite repart la minute suivante
    as_($users[2]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();
    $this->travel(61)->seconds();
    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => false])->assertOk();
});

it("renvoie mes pièces gagnées dans le bilan de fin de partie", function () {
    $users = makeUsers(3);
    app(GoldWallet::class)->earnPlaytime($users[0], 115, setupRoom(makeUsers(3), false)->id); // presque au plafond
    $room = playRoom($users);

    $this->travel(12)->minutes();
    as_($users[2]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();
    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();   // fin de partie

    as_($users[0]);
    expect($this->getJson("/api/rooms/{$room->id}/summary")->assertOk()->json('gold'))
        ->toBe(['minutes' => 12, 'coins' => 5, 'bonus' => 10, 'capped' => true, 'balance' => 130]);
    as_($users[1]);
    expect($this->getJson("/api/rooms/{$room->id}/summary")->json('gold'))
        ->toBe(['minutes' => 12, 'coins' => 12, 'bonus' => 10, 'capped' => false, 'balance' => 22]);
});
