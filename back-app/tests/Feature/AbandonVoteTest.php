<?php

// Abandon définitif et votes en cours de partie (communs à tous les jeux), testés sur le Tarot.
// Helpers (makeUsers, setupRoom, state, orderedPlayers, dealAll, expireTurn…) : TarotGameFlowTest.php

use App\Game\Events\GameOver;
use App\Game\Jobs\VoteTimeout;
use App\Game\Support\{Presence, Votes};
use App\Games\TarotAfricain\Events\{AllPlayersAnnounced, CardPlayed, DealerSet, RoundScored, TrickResolved};
use App\Models\{Game, GameResult};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, Event};

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake([DealerSet::class, AllPlayersAnnounced::class, CardPlayed::class, TrickResolved::class, RoundScored::class, GameOver::class]);

    $GLOBALS['gameId'] = Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ])->id;
});

/** Partie à 3 lancée (donneur désigné, pas encore distribuée) ; renvoie [room, joueurs dans l'ordre des sièges]. */
function startedGame(): array
{
    $users = makeUsers(3);
    $room  = setupRoom($users);
    as_($users[0]);
    test()->postJson("/api/rooms/{$room->id}/game/init")->assertOk();

    return [$room, orderedPlayers($room)];
}

function setLives($room, array $lives): void
{
    $s = state($room);
    foreach ($lives as $id => $l) {
        $s['lives'][(string) $id] = $l;
    }
    Cache::put("game:{$room->id}", $s, 3600);
}

// ----- Abandon définitif (≠ quitter l'écran) -------------------------------------

it("élimine tout de suite un joueur qui abandonne entre deux manches, sans retour possible", function () {
    [$room, $p] = startedGame();
    $quitter = $p[2];

    as_($quitter);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertStatus(409);

    expect(state($room)['lives'][(string) $quitter->id])->toBe(0);
    // il ne peut plus reprendre la main (« présent » refusé) ni voter
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => false])->assertStatus(409);
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertStatus(403);

    as_($p[0]);
    $players = $this->getJson("/api/rooms/{$room->code}/state")->assertOk()->json('room.players');
    expect(collect($players)->firstWhere('id', $quitter->id)['abandoned'])->toBeTrue();

    // la partie continue à 2 : la distribution l'ignore
    dealAll($room, [$p[0], $p[1]]);
    expect(state($room)['hands'][(string) $quitter->id])->toBe([]);
});

it("laisse l'IA finir la manche d'un joueur qui abandonne en cours de manche, puis l'élimine", function () {
    [$room, $p] = startedGame();
    $byId    = collect($p)->keyBy(fn ($u) => (string) $u->id)->all();
    $quitter = (string) $p[1]->id;
    dealAll($room, $p);

    as_($p[1]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();
    expect(state($room)['lives'][$quitter])->toBeGreaterThan(0); // pas encore éliminé

    // l'IA joue ses tours (presque aussitôt) ; les autres jouent normalement
    $guard = 0;
    while (in_array(state($room)['phase'], ['announcing', 'playing', 'excuse'], true)) {
        expect(++$guard)->toBeLessThan(200);
        $s   = state($room);
        $cur = (string) orderedPlayers($room)[$s['currentPlayerIndex']]->id;

        if ($cur === $quitter) {
            [$min, $max] = config('game.ai_think_seconds');
            expect($s['turnDeadline'] - $s['turnStartsAt'])->toBeGreaterThanOrEqual($min * 1000)->toBeLessThanOrEqual($max * 1000);
            expireTurn($room);
            continue;
        }

        as_($byId[$cur]);
        if ($s['phase'] === 'announcing') {
            $isLast = count($s['announcements']) === 2;
            $count  = $isLast && $s['cardsPerPlayer'] - array_sum($s['announcements']) === 0 ? 1 : 0;
            $this->postJson("/api/rooms/{$room->id}/tarot-africain/announce", ['count' => $count])->assertOk();
        } else {
            $card = $s['hands'][$cur][0];
            $this->postJson("/api/rooms/{$room->id}/tarot-africain/play", [
                'card_id' => $card['id'], 'excuse_value' => $card['value'] === null ? 0 : null,
            ])->assertOk();
        }
    }

    expect(state($room)['lives'][$quitter])->toBe(0)
        ->and(state($room)['eliminatedRound'][$quitter])->toBe(1);
});

it("termine la partie si l'abandon ne laisse qu'un joueur en vie", function () {
    [$room, $p] = startedGame();
    $s = state($room);
    $s['lives'][(string) $p[2]->id] = 0; // déjà éliminé à la 1re manche
    $s['eliminatedRound'][(string) $p[2]->id] = 1;
    $s['round'] = 2;
    Cache::put("game:{$room->id}", $s, 3600);

    as_($p[1]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk();

    Event::assertDispatched(GameOver::class, fn ($e) => $e->winnerIds === [(string) $p[0]->id]);
    expect($room->fresh()->status->value)->toBe('finished');
    $results = GameResult::where('room_id', $room->id)->get()->keyBy('user_id');
    expect($results[$p[0]->id]->rank)->toBe(1)->and($results[$p[0]->id]->is_winner)->toBeTrue()
        ->and($results[$p[1]->id]->rank)->toBe(2)   // éliminé après $p[2]
        ->and($results[$p[2]->id]->rank)->toBe(3);
});

// ----- Votes (arrêter la partie, passer un absent en IA) -------------------------

it("arrête la partie à la majorité absolue et classe sur les vies actuelles (ex aequo gagnants)", function () {
    [$room, $p] = startedGame();
    setLives($room, [$p[0]->id => 6, $p[1]->id => 6, $p[2]->id => 3]);

    as_($p[0]);
    $vote = $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertOk()->json('vote');
    expect($vote['needed'])->toBe(2)->and($vote['yes'])->toBe([(string) $p[0]->id])->and($vote['status'])->toBe('pending');

    // un seul vote à la fois ; on ne vote pas deux fois
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertStatus(409);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => true])->assertStatus(409);
    expect($this->getJson("/api/rooms/{$room->code}/state")->json('vote.id'))->toBe($vote['id']);

    as_($p[1]);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => true])->assertOk()->assertJsonPath('vote.status', 'passed');

    expect($room->fresh()->status->value)->toBe('finished');
    $winners = collect([(string) $p[0]->id, (string) $p[1]->id])->sort()->values()->all();
    Event::assertDispatched(GameOver::class, fn ($e) => $e->reason === 'stopped'
        && collect($e->winnerIds)->sort()->values()->all() === $winners);

    $results = GameResult::where('room_id', $room->id)->get()->keyBy('user_id');
    expect($results[$p[0]->id]->rank)->toBe(1)->and($results[$p[1]->id]->rank)->toBe(1)
        ->and($results[$p[0]->id]->is_winner)->toBeTrue()->and($results[$p[1]->id]->is_winner)->toBeTrue()
        ->and($results[$p[2]->id]->rank)->toBe(3)->and($results[$p[2]->id]->is_winner)->toBeFalse();
});

it("rejette le vote dès que la majorité devient impossible, ou à la fin du temps", function () {
    [$room, $p] = startedGame();

    as_($p[0]);
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertOk();
    as_($p[1]);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => false])->assertOk()->assertJsonPath('vote.status', 'pending');
    as_($p[2]);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => false])->assertOk()->assertJsonPath('vote.status', 'failed');
    expect($room->fresh()->status->value)->not->toBe('finished')
        ->and($this->getJson("/api/rooms/{$room->code}/state")->json('vote'))->toBeNull();

    // nouveau vote, personne ne répond : échec à l'échéance (pas avant)
    as_($p[0]);
    $vote = $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertOk()->json('vote');
    app()->call([new VoteTimeout($room->id, $vote['id']), 'handle']);
    expect(app(Votes::class)->current($room->id))->not->toBeNull();

    $this->travelTo(Carbon::createFromTimestampMs($vote['endsAt'] + 1));
    app()->call([new VoteTimeout($room->id, $vote['id']), 'handle']);
    expect(app(Votes::class)->current($room->id))->toBeNull()
        ->and($room->fresh()->status->value)->not->toBe('finished');
});

it("passe un absent en IA par un vote des présents, jusqu'à son retour", function () {
    [$room, $p] = startedGame();
    $absent   = (string) $p[2]->id;
    $presence = app(Presence::class);

    // un joueur présent ne peut pas être visé
    as_($p[0]);
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'ai', 'target' => $absent])->assertStatus(422);

    as_($p[2]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();

    // votants : les 2 présents (la cible ne vote pas) → il faut 2 « oui »
    as_($p[0]);
    $vote = $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'ai', 'target' => $absent])->assertOk()->json('vote');
    expect($vote['voters'])->toHaveCount(2)->and($vote['needed'])->toBe(2)->and($vote['targetName'])->toBe($p[2]->firstname);
    as_($p[2]);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => false])->assertStatus(403);
    as_($p[1]);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => true])->assertOk()->assertJsonPath('vote.status', 'passed');
    expect($presence->isAutoplay($room->id, $absent))->toBeTrue();

    // il revient : il reprend la main
    as_($p[2]);
    $this->postJson("/api/rooms/{$room->id}/presence", ['away' => false])->assertOk();
    expect($presence->isAutoplay($room->id, $absent))->toBeFalse();
});

it("termine la manche en cours quand l'arrêt est voté pendant une manche, puis arrête la partie", function () {
    [$room, $p] = startedGame();
    $byId = collect($p)->keyBy(fn ($u) => (string) $u->id)->all();
    dealAll($room, $p); // manche 1 en cours (annonces)

    as_($p[0]);
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertOk();
    as_($p[1]);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => true])->assertOk()->assertJsonPath('vote.status', 'passed');

    // la partie continue jusqu'à la fin de la manche
    expect($room->fresh()->status->value)->not->toBe('finished')
        ->and(state($room)['stopRequested'])->toBeTrue()
        ->and($this->getJson("/api/rooms/{$room->code}/state")->json('state.stopRequested'))->toBeTrue();
    Event::assertNotDispatched(GameOver::class);
    // pas de second vote d'arrêt
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertStatus(409);

    announceAll($room, $byId);
    playRound($room, $byId);

    // manche décomptée, puis fin de partie (pas de manche suivante)
    Event::assertDispatched(RoundScored::class);
    Event::assertDispatched(GameOver::class, fn ($e) => $e->reason === 'stopped');
    expect($room->fresh()->status->value)->toBe('finished')
        ->and(GameResult::where('room_id', $room->id)->count())->toBe(3);
});

it("adopte tout de suite un vote si le proposant est le seul votant", function () {
    [$room, $p] = startedGame();
    foreach ([$p[1], $p[2]] as $u) {
        as_($u);
        $this->postJson("/api/rooms/{$room->id}/presence", ['away' => true])->assertOk();
    }

    as_($p[0]);
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertOk()
        ->assertJsonPath('vote.needed', 1)->assertJsonPath('vote.status', 'passed');
    expect($room->fresh()->status->value)->toBe('finished');
});

it("ajoute une colonne « Fin » au bilan quand les vies changent hors manche (arrêt voté)", function () {
    [$room, $p] = startedGame();
    as_($p[2]);
    $this->postJson("/api/rooms/{$room->id}/abandon")->assertOk(); // éliminé entre deux manches
    as_($p[0]);
    $this->postJson("/api/rooms/{$room->id}/votes", ['type' => 'stop'])->assertOk();
    as_($p[1]);
    $this->postJson("/api/rooms/{$room->id}/votes/current", ['yes' => true])->assertOk();

    $summary = $this->getJson("/api/rooms/{$room->id}/summary")->assertOk()->json();
    $start   = $summary['startLives'];
    $byId    = collect($summary['players'])->keyBy('id');
    expect($summary['reason'])->toBe('stopped')
        ->and($summary['rounds'])->toBe(0)
        ->and(array_column($summary['columns'], 'label'))->toBe(['Départ', 'Fin'])
        ->and($byId[(string) $p[2]->id]['lives'])->toBe([$start, 0])
        ->and($byId[(string) $p[0]->id]['lives'])->toBe([$start, $start])
        // l'abandon ne compte pas dans les statistiques
        ->and($byId[(string) $p[2]->id]['stats']['livesLost'])->toBe(0);
});
