<?php

// Test de bout en bout du Tarot Africain via les routes HTTP réelles.
// Pas de pdo_sqlite sous Laragon → base MySQL dédiée (créée une fois : CREATE DATABASE tarot_api_test).
// Lancer (Git Bash) :
//   DB_CONNECTION=mysql DB_DATABASE=tarot_api_test php artisan test --filter=TarotGameFlow

use App\Game\Events\GameOver;
use App\Games\TarotAfricain\Events\{AllPlayersAnnounced, CardPlayed, DealerSet, RoundScored, TrickResolved};
use App\Game\Jobs\TurnTimeout;
use App\Games\TarotAfricain\Jobs\NextRoundTimeout;
use App\Models\{Game, Room, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Event};
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake([DealerSet::class, AllPlayersAnnounced::class, CardPlayed::class, TrickResolved::class, RoundScored::class, GameOver::class]);

    $GLOBALS['gameId'] = Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ])->id;
});

function makeUsers(int $n): array
{
    // (UserFactory obsolète : il remplit encore 'name', colonne supprimée)
    return collect(range(1, $n))->map(fn($i) => User::create([
        'firstname' => "P$i", 'lastname' => 'T', 'email' => uniqid("p$i") . '@test.local', 'password' => 'secret',
    ]))->all();
}

function as_(User $u): void
{
    Sanctum::actingAs($u);
}

/** Crée un salon avec $n joueurs (le 1er est host) et le lance. */
function setupRoom(array $users, bool $start = true): Room
{
    as_($users[0]);
    $room = test()->postJson('/api/rooms', ['game' => 'tarot_africain'])->assertCreated()->json();
    foreach (array_slice($users, 1) as $u) {
        as_($u);
        test()->postJson("/api/rooms/{$room['code']}/join")->assertOk();
    }
    if ($start) {
        as_($users[0]);
        test()->postJson("/api/rooms/{$room['id']}/start")->assertOk();
    }
    return Room::findOrFail($room['id']);
}

function state(Room $room): array
{
    return Cache::get("game:{$room->id}") ?? [];
}

function orderedPlayers(Room $room): array
{
    // même ordre que GameService::formatPlayers
    return $room->fresh()->players->sortBy(fn($u) => $u->pivot->position)->values()->all();
}

/** Distribue : chaque joueur appelle /deal, comme le front. */
function dealAll(Room $room, array $users): void
{
    foreach ($users as $u) {
        as_($u);
        test()->postJson("/api/rooms/{$room->id}/tarot-africain/deal")->assertOk();
    }
}

/** Fait annoncer tous les vivants dans l'ordre du serveur, en respectant la règle du dernier. */
function announceAll(Room $room, array $byId): void
{
    $s = state($room);
    $alive = collect($s['lives'])->filter(fn($l) => $l > 0)->count();
    for ($k = 0; $k < $alive; $k++) {
        $s       = state($room);
        $players = orderedPlayers($room);
        $cur     = $players[$s['currentPlayerIndex']];
        $isLast  = $k === $alive - 1;
        $forbid  = $s['cardsPerPlayer'] - array_sum($s['announcements']);
        $count   = random_int(0, $s['cardsPerPlayer']);
        if ($isLast && $count === $forbid) {
            $count = $count > 0 ? $count - 1 : $count + 1;
        }
        as_($byId[(string) $cur->id]);
        test()->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => $count])->assertOk();
    }
}

/** Joue toutes les cartes de la manche ; renvoie le nb de cartes jouées. */
function playRound(Room $room, array $byId): int
{
    $played = 0;
    while (in_array(state($room)['phase'] ?? null, ['playing', 'excuse'], true)) {
        $s       = state($room);
        $players = orderedPlayers($room);
        $cur     = (string) $players[$s['currentPlayerIndex']]->id;

        // manche à 1 carte : cartes déjà retournées, le propriétaire de l'Excuse choisit sa valeur
        if ($s['phase'] === 'excuse') {
            as_($byId[$cur]);
            test()->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 22])->assertOk();
            continue;
        }

        $card    = $s['hands'][$cur][0] ?? null;
        expect($card)->not->toBeNull("le joueur courant $cur n'a plus de carte");
        as_($byId[$cur]);
        test()->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
            'card_id' => $card['id'],
            'excuse_value' => $card['value'] === null ? [0, 22][random_int(0, 1)] : null,
        ])->assertOk();
        $played++;
        expect($played)->toBeLessThan(200);
    }
    return $played;
}

// =============================================================================

it('refuse de lancer une partie à 2 joueurs', function () {
    $users = makeUsers(2);
    $room  = setupRoom($users, start: false);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/start")->assertStatus(422);
});

foreach ([3, 4, 5] as $n) {
    it("joue une partie complète à $n joueurs jusqu'à GameOver", function () use ($n) {
        $users = makeUsers($n);
        $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
        $room  = setupRoom($users);

        as_($users[0]);
        $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

        $rounds = 0;
        while (!Event::dispatched(GameOver::class)->count()) {
            $rounds++;
            expect($rounds)->toBeLessThan(300, 'boucle infinie : la partie ne finit jamais');

            $s = state($room);
            expect($s['phase'])->toBe('dealing', "manche $rounds : phase attendue 'dealing'");

            dealAll($room, $users);
            $s = state($room);
            $aliveCount = collect($s['lives'])->filter(fn($l) => $l > 0)->count();
            expect($aliveCount)->toBeGreaterThanOrEqual(2);
            if ($aliveCount === 2) {
                $duelRounds = ($duelRounds ?? 0) + 1;
                expect($s['cardsPerPlayer'])->toBeLessThanOrEqual(7, 'à 2 joueurs : 7 cartes max');
            }
            foreach ($s['lives'] as $id => $l) {
                expect(count($s['hands'][$id] ?? []))->toBe($l > 0 ? $s['cardsPerPlayer'] : 0, "main du joueur $id, manche $rounds");
            }

            $blind  = $s['cardsPerPlayer'] === 1;
            $before = Event::dispatched(RoundScored::class)->count();
            announceAll($room, $byId);
            // manche à 1 carte : cartes retournées d'un coup (choix de l'Excuse éventuel), pas de tour de jeu
            expect(state($room)['phase'] ?? 'finished')->toBeIn($blind ? ['excuse', 'scoring', 'finished'] : ['playing']);

            playRound($room, $byId);
            expect(Event::dispatched(RoundScored::class)->count())->toBe($before + 1, "RoundScored manquant manche $rounds");

            if (!Event::dispatched(GameOver::class)->count()) {
                // Écran de fin de manche : rien ne repart tant que l'host n'a pas cliqué
                $s = state($room);
                expect($s['phase'])->toBe('scoring');
                expect($s['lastResults'])->toHaveCount($n);

                as_($users[1]); // un invité ne peut pas lancer la suite
                $this->postJson("/api/rooms/{$room->id}/tarot-africain/next-round", ['round' => $s['round']])->assertForbidden();
                expect(state($room)['phase'])->toBe('scoring');

                as_($users[0]);
                $this->postJson("/api/rooms/{$room->id}/tarot-africain/next-round", ['round' => $s['round']])->assertOk();
                // double clic : sans effet
                $this->postJson("/api/rooms/{$room->id}/tarot-africain/next-round", ['round' => $s['round']])->assertOk();
                expect(state($room)['round'])->toBe($s['round'] + 1);
            }
        }

        // Chaque manche : 1 DealerSet (1re donne + 1 par clic de l'host sur « Manche suivante »)
        expect(Event::dispatched(DealerSet::class)->count())->toBe($rounds);
        Event::assertDispatched(DealerSet::class, fn($e) => count($e->playerIds) === $n);

        // fin de partie = au plus 1 survivant
        $over = Event::dispatched(GameOver::class)->first()[0];
        expect(count($over->survivors))->toBeLessThanOrEqual(1);

        // après GameOver : salon 'finished', pas de relance, résultat dispo pour un refresh
        expect($room->fresh()->status->value)->toBe('finished');
        as_($users[0]);
        $this->postJson("/api/rooms/{$room->id}/game/init")->assertStatus(409);
        $this->getJson("/api/rooms/{$room->code}/state")->assertOk()
            ->assertJsonPath('state', null)
            ->assertJsonPath('gameOver.winnerId', $over->winnerId);

        dump("$n joueurs : partie terminée en $rounds manche(s), dont " . ($duelRounds ?? 0) . " en duel");
    });
}

// ----- Garde-fous attendus (chaque échec = bug) ------------------------------

it('refuse une annonce supérieure au nombre de cartes', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);

    $s   = state($room);
    $cur = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;
    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => 99])->assertStatus(400);
});

it('refuse de jouer une carte pendant la phase d\'annonce', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);

    $s   = state($room);
    $cur = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;
    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => $s['hands'][$cur][0]['id']]);
    expect(count(state($room)['hands'][$cur]))->toBe($s['cardsPerPlayer'], 'une carte a été jouée pendant les annonces');
});

it('refuse une annonce pendant la phase de jeu', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);

    $s   = state($room);
    $cur = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;
    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => 0])->assertStatus(400);
});

it('renvoie une erreur quand on joue hors de son tour', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);

    $s       = state($room);
    $players = orderedPlayers($room);
    $other   = (string) $players[($s['currentPlayerIndex'] + 1) % 3]->id;
    as_($byId[$other]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => $s['hands'][$other][0]['id']])
        ->assertStatus(400);
});

it('ne réinitialise pas une partie en cours si /dealer est rappelé (refresh du host)', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);

    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init");
    expect(state($room)['phase'])->toBe('playing', 'la partie a été remise à zéro');
});

it('refuse /dealer par un joueur non-host', function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertStatus(403);
});

it("refuse les actions du Tarot à quelqu'un qui n'est pas dans la partie", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    as_(makeUsers(1)[0]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/deal")->assertStatus(403);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => 0])->assertStatus(403);
});

it("refuse les routes du Tarot pour une partie d'un autre jeu", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, start: false);
    $other = Game::create([
        'name' => 'Autre jeu', 'slug' => 'autre_jeu',
        'min_players' => 2, 'max_players' => 4, 'url' => '/autre', 'description' => 'test',
    ]);
    $room->update(['game_id' => $other->id]);

    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/deal")->assertStatus(404);
});

it('indique le jeu de la partie dans /state', function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    expect($this->getJson("/api/rooms/{$room->code}/state")->assertOk()->json('room.game'))->toBe('tarot_africain');
});

it('refuse /start par un joueur non-host', function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, start: false);
    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/start")->assertStatus(403);
});

it("exige une valeur 0 ou 22 pour l'Excuse", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);

    // on place l'Excuse dans la main du joueur courant
    $s   = state($room);
    $cur = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;
    $s['hands'][$cur][0] = ['id' => 0, 'name' => "L'Excuse", 'value' => null, 'image' => '/tarot_card/0.jpg'];
    Cache::put("game:{$room->id}", $s, 3600);

    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0])->assertStatus(400);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 5])->assertStatus(400);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 22])->assertOk();
    expect(state($room)['trick'][0]['excuseValue'])->toBe(22);
});

it("renvoie l'état de la partie pour reprendre après un refresh", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);

    // avant /dealer : state null
    as_($users[1]);
    $this->getJson("/api/rooms/{$room->code}/state")->assertOk()->assertJsonPath('state', null);

    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);

    as_($users[1]);
    $res = $this->getJson("/api/rooms/{$room->code}/state")->assertOk()->json();
    $s   = state($room);
    expect($res['myId'])->toBe($users[1]->id)
        ->and($res['room']['id'])->toBe($room->id)
        ->and(count($res['room']['players']))->toBe(3)
        ->and($res['state']['phase'])->toBe('playing')
        ->and($res['state']['currentPlayerIndex'])->toBe($s['currentPlayerIndex'])
        ->and(count($res['state']['announcements']))->toBe(3)
        ->and($res['state']['myHand'])->toBe($s['hands'][(string) $users[1]->id])
        ->and(array_values($res['state']['handCounts']))->toBe([$s['cardsPerPlayer'], $s['cardsPerPlayer'], $s['cardsPerPlayer']]);

    // un étranger n'y a pas accès
    as_(makeUsers(1)[0]);
    $this->getJson("/api/rooms/{$room->code}/state")->assertStatus(403);
});

it('fonctionne avec le UserFactory', function () {
    $u = User::factory()->create();
    expect($u->firstname)->not->toBeEmpty();
});

it('redistribue 7 cartes en duel après la manche à 1 carte', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    // On force : un joueur éliminé, manche à 1 carte, vies hautes pour que personne ne meure
    $s = state($room);
    $dead = (string) $users[2]->id;
    foreach ($s['lives'] as $id => $l) $s['lives'][$id] = ((string) $id === $dead) ? 0 : 10;
    $s['cardsPerPlayer'] = 1;
    // le donneur ne doit pas pointer sur le mort
    $players = orderedPlayers($room);
    $s['dealerIndex'] = collect($players)->search(fn($p) => (string) $p->id !== $dead);
    Cache::put("game:{$room->id}", $s, 3600);

    dealAll($room, $users);
    $s = state($room);
    expect(count($s['hands'][$dead]))->toBe(0);
    announceAll($room, $byId);
    playRound($room, $byId);

    // une seule perte de vie max (1 carte) → les 2 survivants continuent, en duel à 7 cartes
    Event::assertNotDispatched(GameOver::class);
    expect(state($room)['phase'])->toBe('scoring');
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/next-round", ['round' => state($room)['round']])->assertOk();
    $s = state($room);
    expect($s['phase'])->toBe('dealing')
        ->and($s['cardsPerPlayer'])->toBe(7);
    dealAll($room, $users);
    $s = state($room);
    foreach ($s['lives'] as $id => $l) {
        expect(count($s['hands'][$id]))->toBe($l > 0 ? 7 : 0);
    }
});

// ----- Manche à 1 carte : on voit les cartes des autres, pas la sienne ----------

/** Prépare une manche à 1 carte à 3 joueurs, avec les cartes imposées (valeurs, null = Excuse). */
function blindRound(array $users, array $values): Room
{
    $room = setupRoom($users);
    as_($users[0]);
    test()->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    $s = state($room);
    $s['cardsPerPlayer'] = 1;
    Cache::put("game:{$room->id}", $s, 3600);
    dealAll($room, $users);

    $s = state($room);
    foreach (orderedPlayers($room) as $i => $p) {
        $v = $values[$i];
        $s['hands'][(string) $p->id] = [['id' => $v ?? 0, 'name' => "C$v", 'value' => $v, 'image' => '']];
    }
    Cache::put("game:{$room->id}", $s, 3600);

    return $room;
}

it('manche à 1 carte : chacun voit les cartes des autres mais pas la sienne', function () {
    $users = makeUsers(3);
    $room  = blindRound($users, [5, 12, 20]);
    $players = orderedPlayers($room);

    foreach ($players as $i => $p) {
        as_($p);
        $deal = $this->postJson("/api/rooms/{$room->id}/tarot-africain/deal")->assertOk()->json();
        expect($deal['hand'])->toBe([])
            ->and(array_keys($deal['blindCards']))->not->toContain((string) $p->id)
            ->and($deal['blindCards'])->toHaveCount(2);

        $view = $this->getJson("/api/rooms/{$room->code}/state")->assertOk()->json('state');
        expect($view['myHand'])->toBe([])
            ->and($view['blindCards'])->toHaveCount(2)
            ->and(array_keys($view['blindCards']))->not->toContain((string) $p->id);
    }
});

it('manche à 1 carte : toutes les cartes sont retournées d\'un coup après les annonces', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = blindRound($users, [5, 12, 20]);
    announceAll($room, $byId);

    // pas de tour de jeu : le pli est résolu directement
    $s = state($room);
    expect($s['phase'])->toBe('scoring');
    foreach ($s['hands'] as $hand) expect($hand)->toBe([]);
    $winner = (string) orderedPlayers($room)[2]->id;
    expect($s['tricksWon'][$winner])->toBe(1);
    Event::assertDispatched(TrickResolved::class, fn($e) => (string) $e->winnerId === $winner);
});

it("manche à 1 carte : le propriétaire de l'Excuse choisit sa valeur une fois les cartes retournées", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = blindRound($users, [null, 12, 20]);
    $owner = orderedPlayers($room)[0];
    $other = orderedPlayers($room)[1];
    announceAll($room, $byId);

    $s = state($room);
    expect($s['phase'])->toBe('excuse')
        ->and($s['trick'])->toHaveCount(3)
        ->and((string) orderedPlayers($room)[$s['currentPlayerIndex']]->id)->toBe((string) $owner->id);

    as_($other);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 22])->assertStatus(400);
    as_($owner);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 7])->assertStatus(400);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 22])->assertOk();

    $s = state($room);
    expect($s['phase'])->toBe('scoring')
        ->and($s['tricksWon'][(string) $owner->id])->toBe(1);
});

it("manche à 1 carte : l'IA choisit la valeur de l'Excuse si le joueur ne le fait pas", function () {
    $users = makeUsers(3);
    $room  = blindRound($users, [null, 12, 20]);
    $owner = (string) orderedPlayers($room)[0]->id;

    expireTurn($room);
    expireTurn($room);
    expireTurn($room);
    expect(state($room)['phase'])->toBe('excuse');

    $announced = state($room)['announcements'][$owner];
    expireTurn($room);
    $s = state($room);
    expect($s['phase'])->toBe('scoring')
        ->and($s['tricksWon'][$owner])->toBe($announced > 0 ? 1 : 0);
});

// ----- Minuteur de tour + IA (joueur absent) ----------------------------------

/** Simule l'expiration du minuteur du tour en cours (comme le worker de queue après 20 s). */
function expireTurn(Room $room): void
{
    // on se place juste après l'échéance (qui inclut la pause d'affichage du pli éventuelle)
    test()->travelTo(\Illuminate\Support\Carbon::createFromTimestampMs(state($room)['turnDeadline'] + 1));
    app()->call([new TurnTimeout($room->id, state($room)['turnSeq']), "handle"]);
}

it('démarre un minuteur à chaque tour et l’expose dans /state', function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);

    $s = state($room);
    expect($s['turnSeq'])->toBe(1)
        ->and($s['turnDeadline'] - $s['turnStartsAt'])->toBe(config('game.turn_seconds') * 1000);

    $view = $this->getJson("/api/rooms/{$room->code}/state")->assertOk()->json('state');
    expect($view['turnDeadline'])->toBe($s['turnDeadline'])
        ->and($view['serverNow'])->toBeInt();
});

it("fait annoncer puis jouer l'IA quand le minuteur expire", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);

    $before = state($room);
    expireTurn($room);
    $after = state($room);
    expect(count($after['announcements']))->toBe(1)
        ->and($after['currentPlayerIndex'])->not->toBe($before['currentPlayerIndex'])
        ->and($after['turnSeq'])->toBe($before['turnSeq'] + 1);

    expireTurn($room);
    expireTurn($room);
    expect(state($room)['phase'])->toBe('playing');

    $cur = (string) orderedPlayers($room)[state($room)['currentPlayerIndex']]->id;
    $handBefore = count(state($room)['hands'][$cur]);
    expireTurn($room);
    expect(count(state($room)['hands'][$cur]))->toBe($handBefore - 1)
        ->and(state($room)['trick'])->toHaveCount(1);
});

it("ne fait rien si le joueur a agi avant l'échéance, ni avant l'échéance", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);

    // avant l'échéance : rien
    $seq = state($room)['turnSeq'];
    app()->call([new TurnTimeout($room->id, $seq), "handle"]);
    expect(state($room)['announcements'])->toBeEmpty();

    // le joueur annonce à temps → le job de son tour devient caduc
    $cur = (string) orderedPlayers($room)[state($room)['currentPlayerIndex']]->id;
    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => 0])->assertOk();

    $this->travel(config('game.turn_seconds') + 1)->seconds();
    app()->call([new TurnTimeout($room->id, $seq), "handle"]);
    expect(state($room)['announcements'])->toHaveCount(1);
});

it("joue une partie complète uniquement avec l'IA (aucun coup refusé)", function () {
    $users = makeUsers(4);
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    $turns = 0;
    while (!Event::dispatched(GameOver::class)->count()) {
        expect(++$turns)->toBeLessThan(3000, 'la partie ne finit jamais');

        if (state($room)['phase'] === 'dealing') {
            dealAll($room, $users);
            continue;
        }

        // Fin de manche sans clic de l'host : le filet relance la manche suivante à l'échéance
        if (state($room)['phase'] === 'scoring') {
            $round = state($room)['round'];
            app()->call([new NextRoundTimeout($room->id, $round), "handle"]);
            expect(state($room)['phase'])->toBe('scoring'); // pas avant l'échéance
            test()->travelTo(\Illuminate\Support\Carbon::createFromTimestampMs(state($room)['nextRoundAt'] + 1));
            app()->call([new NextRoundTimeout($room->id, $round), "handle"]);
            expect(state($room)['round'])->toBe($round + 1);
            continue;
        }

        $seq = state($room)['turnSeq'];
        expireTurn($room);
        // un coup refusé laisserait le tour inchangé
        $after = state($room);
        expect($after === [] || ($after['turnSeq'] ?? 0) > $seq || in_array($after['phase'], ['dealing', 'scoring'], true))
            ->toBeTrue("l'IA n'a pas pu jouer (tour $seq)");
    }

    expect($room->fresh()->status->value)->toBe('finished');
});

// Régression (logs prod « Undefined array key » dans autoPlay) : un joueur qui quitte une partie
// en cours pour créer / rejoindre un autre salon ne doit pas être retiré de la partie en cours.
it('garde le joueur dans sa partie en cours quand il crée ou rejoint un autre salon', function () {
    $users = makeUsers(4);
    $game  = setupRoom(array_slice($users, 0, 3));

    // P2 crée un nouveau salon, P3 le rejoint
    as_($users[1]);
    $other = test()->postJson('/api/rooms', ['game' => 'tarot_africain'])->assertCreated()->json();
    as_($users[2]);
    test()->postJson("/api/rooms/{$other['code']}/join")->assertOk();

    expect($game->fresh()->players()->count())->toBe(3);

    // En revanche, quitter un salon d'ATTENTE pour un autre retire bien du premier
    as_($users[3]);
    test()->postJson("/api/rooms/{$other['code']}/join")->assertOk();
    $third = test()->postJson('/api/rooms', ['game' => 'tarot_africain'])->assertCreated()->json();
    expect(Room::findOrFail($other['id'])->players()->pluck('users.id')->all())->not->toContain($users[3]->id);
});

it("refuse de détruire une partie déjà lancée", function () {
    $users = makeUsers(3);
    $game  = setupRoom($users);

    as_($users[0]);
    test()->deleteJson("/api/rooms/{$game->id}")->assertStatus(409);
    expect($game->fresh()->players()->count())->toBe(3);
});

it("donne 5 s à l'IA quand le joueur courant quitte l'écran, 20 s sinon", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn ($u) => (string) $u->id)->all();
    $room  = setupRoom($users);

    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);

    $s = state($room);
    expect($s['phase'])->toBe('announcing')
        ->and($s['turnDeadline'] - $s['turnStartsAt'])->toBe(20_000);

    // Le joueur dont c'est le tour quitte l'écran → son tour est relancé à 5 s
    $cur = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;
    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();

    $s2 = state($room);
    expect($s2['turnSeq'])->toBe($s['turnSeq'] + 1)
        ->and($s2['turnDeadline'] - $s2['turnStartsAt'])->toBe(5_000);
});

it('supprime les rooms où plus personne n\'est connecté', function () {
    $users   = makeUsers(9);
    $busy    = setupRoom(array_slice($users, 0, 3), start: false);
    $empty   = setupRoom(array_slice($users, 3, 3), start: false);
    $started = setupRoom(array_slice($users, 6, 3));

    config(['broadcasting.default' => 'reverb']);
    Illuminate\Support\Facades\Broadcast::shouldReceive('connection->getPusher->getChannels')
        ->andReturn((object) ['channels' => ["presence-lobby.{$busy->id}" => new stdClass()]]);

    $this->travel(3)->minutes();
    $this->artisan('rooms:prune-empty')->assertSuccessful();
    // 1er passage : simple constat, rien n'est supprimé (un refresh ne doit pas tuer la room)
    expect(Room::count())->toBe(3);

    $this->travel(3)->minutes();
    $this->artisan('rooms:prune-empty')->assertSuccessful();

    expect(Room::find($busy->id))->not->toBeNull()
        ->and(Room::find($empty->id))->toBeNull()
        ->and($empty->players()->count())->toBe(0)
        // partie en cours : suppression douce, l'historique des joueurs reste
        ->and(Room::find($started->id))->toBeNull()
        ->and(Room::withTrashed()->find($started->id))->not->toBeNull()
        ->and($started->players()->count())->toBe(3);
});

it("ne supprime rien si Reverb ne répond pas", function () {
    $room = setupRoom(makeUsers(3), start: false);

    config(['broadcasting.default' => 'reverb']);
    Illuminate\Support\Facades\Broadcast::shouldReceive('connection->getPusher->getChannels')
        ->andThrow(new RuntimeException('down'));

    $this->travel(10)->minutes();
    $this->artisan('rooms:prune-empty');
    $this->travel(10)->minutes();
    $this->artisan('rooms:prune-empty');

    expect(Room::find($room->id))->not->toBeNull();
});


it("lance la manche suivante après 5 s si l'host a quitté l'écran de fin de manche", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);
    playRound($room, $byId);

    $s = state($room);
    expect($s['phase'])->toBe('scoring')
        ->and($s['nextRoundAt'] - now()->getTimestampMs())->toBeGreaterThan(config('tarot_africain.round_end_auto_seconds') * 1000 - 2_000); // host présent : délai normal

    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();
    expect(state($room)['nextRoundAt'] - now()->getTimestampMs())->toBeLessThanOrEqual(5_000);

    // refresh pendant l'écran de fin : le bilan est renvoyé par /state
    as_($users[1]);
    $this->getJson("/api/rooms/{$room->code}/state")->assertOk()
        ->assertJsonPath('state.phase', 'scoring')
        ->assertJsonCount(3, 'state.lastResults');
});

// ----- Catalogue et salons (communs à tous les jeux) ---------------------------

it('désigne les jeux par leur slug (fiche, salons publics, création de salon)', function () {
    $users = makeUsers(1);
    as_($users[0]);

    $this->getJson('/api/games/tarot_africain')->assertOk()->assertJsonPath('slug', 'tarot_africain');
    $this->getJson('/api/games/inconnu')->assertNotFound();

    $this->postJson('/api/rooms', ['game' => 'inconnu'])->assertUnprocessable();
    $room = $this->postJson('/api/rooms', ['game' => 'tarot_africain', 'is_public' => true])->assertCreated()->json();
    expect($room['game_id'])->toBe($GLOBALS['gameId']);

    $this->getJson('/api/games/tarot_africain/rooms')->assertOk()->assertJsonCount(1)
        ->assertJsonPath('0.code', $room['code']);
});
