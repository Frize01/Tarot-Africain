<?php

// Test de bout en bout du Tarot Africain via les routes HTTP réelles.
// Pas de pdo_sqlite sous Laragon → base MySQL dédiée (créée une fois : CREATE DATABASE tarot_api_test).
// Lancer (Git Bash) :
//   DB_CONNECTION=mysql DB_DATABASE=tarot_api_test php artisan test --filter=TarotGameFlow

use App\Game\Events\GameOver;
use App\Games\TarotAfricain\Events\{AllPlayersAnnounced, CardPlayed, DealerSet, RoundScored, TrickResolved};
use App\Game\Jobs\TurnTimeout;
use App\Games\TarotAfricain\Jobs\{DealTimeout, NextRoundTimeout};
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

/** État cache OU base (le cache expire au bout d'une heure : longue pause). */
function storedState(Room $room): array
{
    return app(\App\Game\Support\GameStateStore::class)->get($room->id);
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

        // classement final enregistré : un résultat par joueur, toujours au moins un gagnant, classé 1er :
        // le survivant seul, ou (derniers éliminés à la même manche) le plus petit écart, ex aequo possibles
        $results = \App\Models\GameResult::where('room_id', $room->id)->get();
        $winners = $results->where('is_winner', true);
        expect($results)->toHaveCount($n)
            ->and($results->pluck('players')->unique()->all())->toBe([$n])
            ->and($over->winnerIds)->not->toBeEmpty()
            ->and($winners->pluck('user_id')->map(fn($id) => (string) $id)->sort()->values()->all())
                ->toBe(collect($over->winnerIds)->map(fn($id) => (string) $id)->sort()->values()->all())
            ->and($winners->pluck('rank')->unique()->all())->toBe([1])
            ->and($results->where('rank', 1)->count())->toBe($winners->count());
        if ($over->survivors) {
            expect($winners)->toHaveCount(1)
                ->and((string) $winners->first()->user_id)->toBe((string) $over->survivors[0])
                ->and($winners->first()->score)->toBeGreaterThan(0);
        }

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

    // bilan de fin de partie : calculé une fois, relu par les joueurs (même salon supprimé)
    $room->delete();
    $summary = $this->getJson("/api/rooms/{$room->id}/summary")->assertOk()->json();
    $rounds  = $summary['rounds'];
    expect($rounds)->toBeGreaterThan(0)
        ->and($summary['columns'])->toHaveCount($rounds + 1)
        ->and($summary['columns'][0]['label'])->toBe('Départ')
        ->and($summary['players'])->toHaveCount(4)
        ->and($summary['players'][0]['rank'])->toBe(1)
        ->and($summary['players'][0]['isWinner'])->toBeTrue();
    foreach ($summary['players'] as $pl) {
        // une valeur de vies par colonne, qui ne remonte jamais, et cohérente avec le résultat final
        expect($pl['lives'])->toHaveCount($rounds + 1)
            ->and($pl['lives'][0])->toBe($summary['startLives'])
            ->and($pl['lives'][$rounds])->toBe($pl['final'])
            ->and($pl['stats']['roundsPlayed'])->toBeLessThanOrEqual($rounds)
            ->and($pl['stats']['perfectRounds'])->toBeLessThanOrEqual($pl['stats']['roundsPlayed']);
        for ($i = 1; $i <= $rounds; $i++) {
            expect($pl['lives'][$i])->toBeLessThanOrEqual($pl['lives'][$i - 1]);
        }
        expect($pl['stats']['livesLost'])->toBe($summary['startLives'] - $pl['final']);
    }

    // réservé aux joueurs de la partie
    as_(makeUsers(1)[0]);
    $this->getJson("/api/rooms/{$room->id}/summary")->assertForbidden();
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
    Illuminate\Support\Facades\Broadcast::shouldReceive('connection->getPusher->get')
        ->andReturn(['channels' => ["presence-lobby.{$busy->id}" => []]]);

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

// Régression : Reverb renvoie "channels": [] (et non {}) quand plus aucun canal n'est occupé
it("supprime les rooms quand plus personne n'est connecté nulle part", function () {
    $room = setupRoom(makeUsers(3), start: false);

    config(['broadcasting.default' => 'reverb']);
    Illuminate\Support\Facades\Broadcast::shouldReceive('connection->getPusher->get')
        ->andReturn(['channels' => []]);

    $this->travel(3)->minutes();
    $this->artisan('rooms:prune-empty')->assertSuccessful();
    $this->travel(3)->minutes();
    $this->artisan('rooms:prune-empty')->assertSuccessful();

    expect(Room::find($room->id))->toBeNull();
});

it("ne supprime rien si Reverb ne répond pas", function () {
    $room = setupRoom(makeUsers(3), start: false);

    config(['broadcasting.default' => 'reverb']);
    Illuminate\Support\Facades\Broadcast::shouldReceive('connection->getPusher->get')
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

// Régression (prod, 6 déc. 2026) : manche relancée automatiquement, mais aucun client n'a reçu
// DealerSet → personne n'a demandé sa main et la partie est restée bloquée en phase « dealing ».
it("distribue lui-même si aucun client ne demande sa main", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);
    playRound($room, $byId);

    // fin de manche sans clic de l'host : le filet relance la manche 2… que personne ne distribue
    test()->travelTo(\Illuminate\Support\Carbon::createFromTimestampMs(state($room)['nextRoundAt'] + 1));
    app()->call([new NextRoundTimeout($room->id, 1), 'handle']);
    expect(state($room)['phase'])->toBe('dealing')
        ->and(state($room)['round'])->toBe(2);

    // avant l'échéance : rien (les clients ont encore la main)
    app()->call([new DealTimeout($room->id, 2), 'handle']);
    expect(state($room)['phase'])->toBe('dealing');

    // échéance passée : le serveur distribue et la manche démarre
    test()->travelTo(\Illuminate\Support\Carbon::createFromTimestampMs(state($room)['dealAt'] + 1));
    app()->call([new DealTimeout($room->id, 2), 'handle']);
    $s = state($room);
    expect($s['phase'])->toBe('announcing')
        ->and($s)->not->toHaveKey('dealAt');
    foreach ($users as $u) {
        expect($s['hands'][(string) $u->id])->toHaveCount($s['cardsPerPlayer']);
    }

    // les clients qui demandent leur main ensuite la reçoivent, sans redistribuer
    as_($users[1]);
    $hand = $this->postJson("/api/rooms/{$room->id}/tarot-africain/deal")->assertOk()->json('hand');
    expect(collect($hand)->pluck('id')->all())->toBe(collect($s['hands'][(string) $users[1]->id])->pluck('id')->all());

    // un 2e passage du filet (manche déjà distribuée) ne fait rien
    app()->call([new DealTimeout($room->id, 2), 'handle']);
    expect(state($room)['hands'])->toBe($s['hands']);
});

/** Lance une manche et la joue jusqu'au dernier pli (une carte chacun, pli vide). */
function playUntilLastTrick(Room $room, array $users, array $byId): void
{
    as_($users[0]);
    test()->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);

    while (collect(state($room)['hands'])->contains(fn($h) => count($h) > 1) || state($room)['trick'] !== []) {
        $s    = state($room);
        $cur  = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;
        $card = $s['hands'][$cur][0];
        as_($byId[$cur]);
        test()->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
            'card_id' => $card['id'], 'excuse_value' => $card['value'] === null ? 0 : null,
        ])->assertOk();
    }
}

it("ne fait pas perdre plus de vies qu'il n'en reste (stats « vies perdues »)", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    playUntilLastTrick($room, $users, $byId);

    // il reste 1 vie à P1 et son annonce est ratée d'au moins 2 plis, quoi qu'il arrive au dernier pli
    $p1 = (string) $users[0]->id;
    $s  = state($room);
    $s['lives'][$p1]         = 1;
    $s['announcements'][$p1] = $s['tricksWon'][$p1] + 3;
    Cache::put("game:{$room->id}", $s, 3600);

    playRound($room, $byId);

    $result = collect(storedState($room)['history'][0]['results'])->firstWhere('id', $p1);
    expect($result['livesLost'])->toBe(1)
        ->and($result['lives'])->toBe(0);
});

it("départage les derniers joueurs éliminés à la même manche par le plus petit écart", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    playUntilLastTrick($room, $users, $byId);

    // tout le monde à 1 vie, annonces ratées quoi qu'il arrive au dernier pli :
    // écart de P1 = 1 ou 2, celui des autres = 4 ou 5 → tous éliminés, P1 gagne seul
    $s = state($room);
    foreach ($users as $i => $u) {
        $id = (string) $u->id;
        $s['lives'][$id]         = 1;
        $s['announcements'][$id] = $s['tricksWon'][$id] + ($i === 0 ? 2 : 5);
    }
    Cache::put("game:{$room->id}", $s, 3600);

    playRound($room, $byId);

    expect($room->fresh()->status->value)->toBe('finished');
    $results = App\Models\GameResult::where('room_id', $room->id)->get()->keyBy('user_id');
    expect($results[$users[0]->id]->is_winner)->toBeTrue()
        ->and($results[$users[0]->id]->rank)->toBe(1)
        ->and($results[$users[1]->id]->is_winner)->toBeFalse()
        ->and($results[$users[2]->id]->is_winner)->toBeFalse()
        ->and($results[$users[1]->id]->rank)->toBeGreaterThan(1)
        ->and($results[$users[2]->id]->rank)->toBeGreaterThan(1);
});

// ----- Réglages de la partie (lobby) ------------------------------------------------

it("laisse l'hôte choisir la pièce 3D dans le lobby, retrouvée par la table après un refresh", function () {
    config(['game.rooms' => ['salon' => 'Le salon', 'taverne' => 'La taverne']]);
    $users = makeUsers(3);
    $room  = setupRoom($users, start: false);

    as_($users[1]);
    $lobby = $this->postJson("/api/rooms/{$room->code}/join")->assertOk()->json();
    expect($lobby['settings']['room'])->toBe('salon')
        ->and($lobby['settingsSchema']['room'])->toMatchArray(['type' => 'choice', 'default' => 'salon'])
        ->and(array_column($lobby['settingsSchema']['room']['options'], 'value'))->toBe(['salon', 'taverne']);
    $this->putJson("/api/rooms/{$room->id}/settings", ['room' => 'taverne'])->assertForbidden();

    as_($users[0]);
    $this->putJson("/api/rooms/{$room->id}/settings", ['room' => 'grenier'])->assertUnprocessable();
    $this->putJson("/api/rooms/{$room->id}/settings", ['room' => 'taverne'])->assertOk()
        ->assertJsonPath('settings.room', 'taverne')->assertJsonPath('settings.lives', 10);

    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    $this->getJson("/api/rooms/{$room->code}/state")->assertOk()->assertJsonPath('room.settings.room', 'taverne');

    // pièce retirée depuis : on retombe sur celle par défaut
    config(['game.rooms' => ['salon' => 'Le salon']]);
    expect($room->refresh()->gameSettings()['room'])->toBe('salon');
});


it("laisse l'hôte régler le nombre de vies dans le lobby (1 à 20), appliqué au lancement", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users, start: false);

    // réglages en vigueur et possibles renvoyés au lobby, 10 vies par défaut
    as_($users[1]);
    $lobby = $this->postJson("/api/rooms/{$room->code}/join")->assertOk()->json();
    expect($lobby['settings'])->toBe(['lives' => 10, 'simultaneous' => 0, 'spectatorHands' => 1, 'room' => 'salon'])
        ->and($lobby['settingsSchema']['lives'])->toMatchArray(['min' => 1, 'max' => 20]);

    $this->putJson("/api/rooms/{$room->id}/settings", ['lives' => 5])->assertForbidden();

    as_($users[0]);
    $this->putJson("/api/rooms/{$room->id}/settings", ['lives' => 0])->assertUnprocessable();
    $this->putJson("/api/rooms/{$room->id}/settings", ['lives' => 21])->assertUnprocessable();
    $this->putJson("/api/rooms/{$room->id}/settings", ['lives' => 3])->assertOk()->assertJsonPath('settings.lives', 3);

    // visible dans la liste des salons publics de la fiche du jeu
    $this->postJson("/api/rooms/{$room->id}/open-room")->assertOk();
    $public = $this->getJson("/api/rooms/{$GLOBALS['gameId']}/available-rooms")->assertOk()->json();
    expect(collect($public)->firstWhere('id', $room->id)['settings']['lives'])->toBe(3);

    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->putJson("/api/rooms/{$room->id}/settings", ['lives' => 8])->assertStatus(409);

    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    expect(array_values(state($room)['lives']))->toBe([3, 3, 3])
        ->and(state($room)['startLives'])->toBe(3);
    expect($this->getJson("/api/rooms/{$room->code}/state")->json('state.startLives'))->toBe(3);
});

// ----- Mode « cartes simultanées » (réglage d'hôte) -----------------------------

it('mode simultané : chacun pose quand il veut (hors tour), une seule fois, carte cachée aux autres jusqu’à la résolution', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users, start: false);

    // l'hôte active le mode simultané dans le lobby
    as_($users[0]);
    $this->putJson("/api/rooms/{$room->id}/settings", ['simultaneous' => 1])
        ->assertOk()->assertJsonPath('settings.simultaneous', 1);

    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    expect(state($room)['simultaneous'])->toBeTrue();
    // le mode est transmis dès le début de partie (DealerSet), pas seulement via /state :
    // sinon l'hôte, qui a déjà sa main, ne resynchronise jamais et joue en mode séquentiel.
    Event::assertDispatched(DealerSet::class, fn ($e) => $e->simultaneous === true);

    dealAll($room, $users);
    expect(state($room)['cardsPerPlayer'])->toBeGreaterThan(1); // sinon ce serait la manche aveugle
    announceAll($room, $byId);
    expect(state($room)['phase'])->toBe('playing');

    $players = orderedPlayers($room);
    $curIdx  = state($room)['currentPlayerIndex'];

    // 1) un joueur qui N'EST PAS le « currentPlayerIndex » peut poser (pas de tour imposé)
    $otherIdx = ($curIdx + 1) % count($players);
    $pOther   = (string) $players[$otherIdx]->id;
    $cardA    = state($room)['hands'][$pOther][0];
    as_($byId[$pOther]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
        'card_id' => $cardA['id'],
        'excuse_value' => $cardA['value'] === null ? 22 : null,
    ])->assertOk();

    // 2) il ne peut pas rejouer pour ce pli
    $cardA2 = state($room)['hands'][$pOther][0] ?? null;
    if ($cardA2) {
        as_($byId[$pOther]);
        $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
            'card_id' => $cardA2['id'], 'excuse_value' => $cardA2['value'] === null ? 22 : null,
        ])->assertStatus(400);
    }

    // 3) sa carte est CACHÉE aux autres (playerView) tant que le pli n'est pas complet
    $engine   = app(\App\Games\TarotAfricain\TarotAfricainEngine::class);
    $viewerId = (string) $players[$curIdx]->id; // un autre joueur
    $view     = $engine->playerView($room->id, $viewerId);
    $hidden   = collect($view['trick'])->firstWhere('playerId', $pOther);
    expect($hidden)->not->toBeNull()
        ->and($hidden['card'])->toBeNull(); // on voit qu'il a posé, pas quoi
    // le poseur, lui, voit sa propre carte
    $ownView  = $engine->playerView($room->id, $pOther);
    expect(collect($ownView['trick'])->firstWhere('playerId', $pOther)['card']['id'])->toBe($cardA['id']);

    // 4) les deux autres posent → le pli se résout d'un coup (TrickResolved)
    $before = Event::dispatched(TrickResolved::class)->count();
    foreach ($players as $i => $p) {
        $pid = (string) $p->id;
        if ($pid === $pOther) continue;
        $card = state($room)['hands'][$pid][0];
        as_($byId[$pid]);
        $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
            'card_id' => $card['id'], 'excuse_value' => $card['value'] === null ? 22 : null,
        ])->assertOk();
    }

    expect(Event::dispatched(TrickResolved::class)->count())->toBe($before + 1);
    // pli vidé, un gagnant a pris le pli
    expect(state($room)['trick'])->toBe([])
        ->and(array_sum(state($room)['tricksWon']))->toBe(1);
});

/** Joue une manche en mode simultané : chaque vivant pose, dans un ordre varié. Gère la manche aveugle. */
function playRoundSimultaneous(Room $room, array $byId): void
{
    $guard = 0;
    while (in_array(state($room)['phase'] ?? null, ['playing', 'excuse'], true)) {
        expect(++$guard)->toBeLessThan(300, 'boucle infinie en mode simultané');
        $s       = state($room);
        $players = orderedPlayers($room);

        // manche à 1 carte (aveugle) : flux normal — l'Excuse choisit sa valeur
        if ($s['phase'] === 'excuse' || ($s['cardsPerPlayer'] === 1)) {
            $cur = (string) $players[$s['currentPlayerIndex']]->id;
            if ($s['phase'] === 'excuse') {
                as_($byId[$cur]);
                test()->postJson("/api/rooms/{$room->id}/tarot-africain/play", ['card_id' => 0, 'excuse_value' => 22])->assertOk();
            }
            continue;
        }

        $alive     = collect($players)->filter(fn($p) => ($s['lives'][(string) $p->id] ?? 0) > 0);
        $committed = collect($s['trick'])->pluck('playerId')->map(fn($x) => (string) $x)->all();
        $toPlay    = $alive->reject(fn($p) => in_array((string) $p->id, $committed, true))->shuffle();

        if ($toPlay->isEmpty()) {
            break; // le pli devrait s'être résolu
        }

        foreach ($toPlay as $p) {
            $pid  = (string) $p->id;
            $hand = state($room)['hands'][$pid] ?? [];
            if (empty($hand)) {
                continue;
            }
            $card = $hand[0];
            as_($byId[$pid]);
            test()->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
                'card_id'      => $card['id'],
                'excuse_value' => $card['value'] === null ? 22 : null,
            ])->assertOk();
            if ((state($room)['phase'] ?? null) !== 'playing') {
                break; // pli résolu (dernier poseur) → on relit l'état
            }
        }
    }
}

it('mode simultané : joue une partie COMPLÈTE à 3 joueurs jusqu’à GameOver (sans blocage)', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users, start: false);

    as_($users[0]);
    $this->putJson("/api/rooms/{$room->id}/settings", ['simultaneous' => 1])->assertOk();
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    $rounds = 0;
    while (!Event::dispatched(GameOver::class)->count()) {
        expect(++$rounds)->toBeLessThan(300, 'la partie ne finit jamais');

        expect(state($room)['phase'])->toBe('dealing', "manche $rounds : attendu 'dealing'");
        dealAll($room, $users);

        $blind  = state($room)['cardsPerPlayer'] === 1;
        $before = Event::dispatched(RoundScored::class)->count();
        announceAll($room, $byId);

        // manches multi-cartes : la phase est 'playing' avec le minuteur partagé
        if (!$blind) {
            expect(state($room)['phase'])->toBe('playing', "manche $rounds : attendu 'playing' après annonces");
            expect(state($room)['simultaneous'])->toBeTrue();
        }

        playRoundSimultaneous($room, $byId);

        expect(Event::dispatched(RoundScored::class)->count())->toBe($before + 1, "RoundScored manquant manche $rounds");

        if (!Event::dispatched(GameOver::class)->count()) {
            $s = state($room);
            expect($s['phase'])->toBe('scoring');
            as_($users[0]);
            $this->postJson("/api/rooms/{$room->id}/tarot-africain/next-round", ['round' => $s['round']])->assertOk();
            expect(state($room)['round'])->toBe($s['round'] + 1);
        }
    }

    expect($room->fresh()->status->value)->toBe('finished');
});

it('mode simultané : le minuteur partagé se raccourcit dès qu’il ne reste que des absents/IA à poser', function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users, start: false);

    as_($users[0]);
    $this->putJson("/api/rooms/{$room->id}/settings", ['simultaneous' => 1])->assertOk();
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    dealAll($room, $users);
    announceAll($room, $byId);
    expect(state($room)['phase'])->toBe('playing');

    $turnMs = (int) config('game.turn_seconds') * 1000;
    $awayMs = (int) config('game.away_turn_seconds') * 1000;

    // au départ du pli, tout le monde présent → durée humaine complète
    $s0 = state($room);
    expect($s0['turnDeadline'] - $s0['turnStartsAt'])->toBe($turnMs);

    // le joueur courant (présent) pose ; les deux autres sont marqués absents
    $players = orderedPlayers($room);
    $present = (string) $players[$s0['currentPlayerIndex']]->id;
    foreach ($players as $i => $p) {
        if ((string) $p->id === $present) continue;
        as_($byId[(string) $p->id]);
        $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();
    }

    $card = state($room)['hands'][$present][0];
    as_($byId[$present]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
        'card_id' => $card['id'], 'excuse_value' => $card['value'] === null ? 22 : null,
    ])->assertOk();

    // il ne reste que des absents → le minuteur a été relancé court (plus de 20 s figées)
    $s1 = state($room);
    expect($s1['phase'])->toBe('playing')
        ->and($s1['turnDeadline'] - $s1['turnStartsAt'])->toBeLessThanOrEqual($awayMs)
        ->and($s1['turnDeadline'] - $s1['turnStartsAt'])->toBeLessThan($turnMs);
});

it("mode simultané : à l'échéance du minuteur partagé, l'IA pose pour tous ceux qui n'ont pas joué", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users, start: false);

    as_($users[0]);
    $this->putJson("/api/rooms/{$room->id}/settings", ['simultaneous' => 1])->assertOk();
    $this->postJson("/api/rooms/{$room->id}/start")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    dealAll($room, $users);
    announceAll($room, $byId);
    expect(state($room)['phase'])->toBe('playing');

    // un seul joueur pose ; les deux autres laissent filer le temps
    $players = orderedPlayers($room);
    $first   = (string) $players[0]->id;
    $card    = state($room)['hands'][$first][0];
    as_($byId[$first]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
        'card_id' => $card['id'], 'excuse_value' => $card['value'] === null ? 22 : null,
    ])->assertOk();

    // on force l'échéance dans le passé puis on déclenche le filet (comme TurnTimeout)
    $store  = app(\App\Game\Support\GameStateStore::class);
    $s      = $store->get($room->id);
    $turnSeq = $s['turnSeq'];
    $s['turnDeadline'] = now()->getTimestampMs() - 1000;
    $store->save($room->id, $s);

    $before = Event::dispatched(TrickResolved::class)->count();
    app(\App\Games\TarotAfricain\TarotAfricainEngine::class)->autoPlay($room->id, $turnSeq);

    // l'IA a posé pour les 2 absents → pli résolu d'un coup
    expect(Event::dispatched(TrickResolved::class)->count())->toBe($before + 1)
        ->and(array_sum(state($room)['tricksWon']))->toBe(1)
        ->and(state($room)['trick'])->toBe([]);
});

// ----- Pause par l'hôte ---------------------------------------------------------

it("met la partie en pause (hôte seulement) : plus rien ne se joue, puis rend le temps restant", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    // pas pendant la distribution (moins d'une seconde)
    $this->postJson("/api/rooms/{$room->id}/pause")->assertStatus(409);
    dealAll($room, $users);

    $this->travel(8)->seconds();
    $remaining = state($room)['turnDeadline'] - now()->getTimestampMs();
    $oldSeq    = state($room)['turnSeq'];

    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/pause")->assertForbidden();
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/pause")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/pause")->assertStatus(409);

    expect($room->fresh()->paused_at)->not->toBeNull()
        ->and(state($room)['turnDeadline'])->toBeNull()
        ->and(state($room)['paused']['remainingMs'])->toBe($remaining);

    // le temps passe : ni le minuteur d'avant ni l'IA ne jouent, les joueurs non plus
    $this->travel(2)->days();
    app()->call([new TurnTimeout($room->id, $oldSeq), 'handle']);
    app()->call([new TurnTimeout($room->id, storedState($room)['turnSeq']), 'handle']);
    expect(storedState($room)['announcements'])->toBeEmpty();

    $cur = (string) orderedPlayers($room)[storedState($room)['currentPlayerIndex']]->id;
    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => 0])->assertStatus(409);

    // longue pause : le cache a expiré, l'état est relu en base
    Cache::forget("game:{$room->id}");
    expect($this->getJson("/api/rooms/{$room->code}/state")->assertOk()->json('state.pausedAt'))->toBeInt();

    as_($users[1]);
    $this->postJson("/api/rooms/{$room->id}/resume")->assertForbidden();
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/resume")->assertOk();

    $s = state($room);
    expect($room->fresh()->paused_at)->toBeNull()
        ->and($s)->not->toHaveKey('paused')
        ->and($s['turnSeq'])->toBeGreaterThan($oldSeq)
        ->and($s['turnDeadline'] - $s['turnStartsAt'])->toBe($remaining);

    as_($byId[$cur]);
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => 0])->assertOk();
});

it("met en pause l'écran de fin de manche : la manche suivante attend la reprise", function () {
    $users = makeUsers(3);
    $byId  = collect($users)->keyBy(fn($u) => (string) $u->id)->all();
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    announceAll($room, $byId);
    playRound($room, $byId);
    expect(state($room)['phase'])->toBe('scoring');

    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/pause")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/tarot-africain/next-round", ['round' => 1])->assertStatus(409);

    $this->travel(1)->hours();
    app()->call([new NextRoundTimeout($room->id, 1), 'handle']);
    expect(storedState($room)['phase'])->toBe('scoring');

    $this->postJson("/api/rooms/{$room->id}/resume")->assertOk();
    expect(state($room)['nextRoundAt'])->toBeGreaterThan(now()->getTimestampMs());
});

it('garde une partie en pause même vide, puis la supprime après 7 jours', function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/pause")->assertOk();

    config(['broadcasting.default' => 'reverb']);
    Illuminate\Support\Facades\Broadcast::shouldReceive('connection->getPusher->get')
        ->andReturn(['channels' => []]);

    foreach ([3, 3] as $minutes) {
        $this->travel($minutes)->minutes();
        $this->artisan('rooms:prune-empty')->assertSuccessful();
    }
    expect(Room::find($room->id))->not->toBeNull();

    $this->travel(config('game.pause_max_days') + 1)->days();
    $this->artisan('rooms:prune-empty')->assertSuccessful();
    $this->travel(3)->minutes();
    $this->artisan('rooms:prune-empty')->assertSuccessful();
    expect(Room::find($room->id))->toBeNull()
        ->and(Room::withTrashed()->find($room->id))->not->toBeNull();
});

it('liste les parties en cours du joueur, en pause ou non, sauf celles abandonnées', function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);
    as_($users[0]);

    $list = $this->getJson('/api/me/games/tarot_africain/running')->assertOk()->json();
    expect($list)->toHaveCount(1)
        ->and($list[0]['code'])->toBe($room->code)
        ->and($list[0]['pausedAt'])->toBeNull()
        ->and($list[0]['isHost'])->toBeTrue()
        ->and($list[0]['players'])->toHaveCount(3);

    $this->postJson("/api/rooms/{$room->id}/pause")->assertOk();
    expect($this->getJson('/api/me/games/tarot_africain/running')->json('0.pausedAt'))->not->toBeNull();

    as_($users[2]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();
    expect($this->getJson('/api/me/games/tarot_africain/running')->assertOk()->json())->toBeEmpty();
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

it('classe les joueurs avec ex aequo (rang « compétition »)', function () {
    expect(\App\Game\Support\GameResults::ranks([
        'a' => [1, 3],   // survivant, 3 vies
        'b' => [0, 5],   // éliminé à la manche 5
        'c' => [0, 5],   // éliminé à la même manche → ex aequo
        'd' => [0, 2],   // éliminé en premier
    ]))->toBe(['a' => 1, 'b' => 2, 'c' => 2, 'd' => 4]);
});

it('renvoie les stats du joueur et le classement du jeu', function () {
    [$alice, $bob] = makeUsers(2);
    $rooms = collect(range(1, 3))->map(fn () => Room::create([
        'code' => strtoupper(\Illuminate\Support\Str::random(6)), 'status' => 'finished', 'game_id' => $GLOBALS['gameId'],
    ]));
    $results = app(\App\Game\Support\GameResults::class);
    // Alice gagne les 2 premières, Bob la 3e
    foreach ($rooms as $i => $room) {
        $this->travel(1)->minutes();
        $aliceWins = $i < 2;
        $results->record($room->id, [
            ['userId' => (string) $alice->id, 'rank' => $aliceWins ? 1 : 2, 'isWinner' => $aliceWins, 'score' => $aliceWins ? 4 : 0],
            ['userId' => (string) $bob->id, 'rank' => $aliceWins ? 2 : 1, 'isWinner' => !$aliceWins, 'score' => $aliceWins ? 0 : 2],
        ]);
    }
    // enregistrer deux fois la même partie ne la compte pas deux fois
    $results->record($rooms[0]->id, [
        ['userId' => (string) $alice->id, 'rank' => 1, 'isWinner' => true, 'score' => 4],
        ['userId' => (string) $bob->id, 'rank' => 2, 'isWinner' => false, 'score' => 0],
    ]);

    // un invité qui gagne n'apparaît pas au classement (mais garde ses stats)
    $guest = User::create(['firstname' => 'Invité', 'lastname' => '', 'email' => uniqid('g') . '@guest.local', 'password' => 'x', 'is_guest' => true]);
    foreach (range(1, 3) as $k) {
        $results->record(Room::create(['code' => "GST{$k}XX", 'status' => 'finished', 'game_id' => $GLOBALS['gameId']])->id, [
            ['userId' => (string) $guest->id, 'rank' => 1, 'isWinner' => true],
        ]);
    }

    as_($alice);
    $this->getJson('/api/me/stats')->assertOk()
        ->assertJsonPath('played', 3)
        ->assertJsonPath('wins', 2)
        ->assertJsonPath('winRate', 67)
        ->assertJsonPath('bestWinStreak', 2)
        ->assertJsonPath('byGame.0.slug', 'tarot_africain')
        ->assertJsonPath('recent.0.won', false)   // la plus récente d'abord
        ->assertJsonPath('recent.0.rank', 2)
        ->assertJsonPath('recent.0.players', 2);

    $this->getJson('/api/games/tarot_africain/leaderboard')->assertOk()
        ->assertJsonPath('0.name', $alice->firstname)
        ->assertJsonPath('0.wins', 2)
        ->assertJsonPath('0.winRate', '67 %')
        ->assertJsonPath('1.wins', 1)
        ->assertJsonCount(2);
});

it("montre les mains aux éliminés seulement, et si l'hôte l'autorise (mode spectateur)", function () {
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    $this->postJson("/api/rooms/{$room->id}/game/init")->assertOk();
    dealAll($room, $users);

    $url = "/api/rooms/{$room->id}/tarot-africain/spectator-hands";
    // joueur en vie : jamais
    as_($users[1]);
    $this->getJson($url)->assertForbidden();

    // éliminé : les mains des autres (pas la sienne)
    $s = state($room);
    $s['lives'][(string) $users[1]->id] = 0;
    Cache::put("game:{$room->id}", $s, 3600);
    $hands = $this->getJson($url)->assertOk()->json('hands');
    expect(array_keys($hands))->toEqualCanonicalizing([(string) $users[0]->id, (string) $users[2]->id])
        ->and($hands[(string) $users[0]->id])->toEqual(array_values($s['hands'][(string) $users[0]->id]));

    // réglage de l'hôte coupé : plus rien
    $room->update(['settings' => array_merge($room->settings ?? [], ['spectatorHands' => 0])]);
    $this->getJson($url)->assertForbidden();
});
