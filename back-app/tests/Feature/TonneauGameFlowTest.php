<?php

use App\Game\Events\GameOver;
use App\Games\LeTonneau\Events\{KegExploded, KegRoundStarted, PlayerChose};
use App\Models\{Game, Room, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Event};
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake([KegRoundStarted::class, PlayerChose::class, KegExploded::class, GameOver::class]);
    // le jeu est créé par sa migration (2026_12_28_000001_add_le_tonneau_game)
});

function tonneauRoom(int $n, int $lives = 3): array
{
    $users = collect(range(1, $n))->map(fn ($i) => User::create([
        'firstname' => "T$i", 'lastname' => 'T', 'email' => uniqid("t$i") . '@test.local', 'password' => 'secret',
    ]))->all();
    Sanctum::actingAs($users[0]);
    $room = test()->postJson('/api/rooms', ['game' => 'le_tonneau'])->assertCreated()->json();
    foreach (array_slice($users, 1) as $u) {
        Sanctum::actingAs($u);
        test()->postJson("/api/rooms/{$room['code']}/join")->assertOk();
    }
    Sanctum::actingAs($users[0]);
    test()->putJson("/api/rooms/{$room['id']}/settings", ['lives' => $lives]);
    test()->postJson("/api/rooms/{$room['id']}/start")->assertOk();
    test()->postJson("/api/rooms/{$room['id']}/game/init")->assertOk();

    return [Room::findOrFail($room['id']), $users];
}

function tonneauState(Room $room): array
{
    return Cache::get("game:{$room->id}") ?? [];
}

/** Ordre des sièges (ids). */
function tonneauSeats(Room $room): array
{
    return $room->fresh()->players->sortBy(fn ($u) => $u->pivot->position)->map(fn ($u) => (string) $u->id)->values()->all();
}

/** Passe la révélation en cours (avance l'horloge et lance la suite comme le job). */
function tonneauNextRound(Room $room): void
{
    $s = tonneauState($room);
    test()->travelTo(\Illuminate\Support\Carbon::createFromTimestampMs($s['revealAt'] + 10));
    app(\App\Games\LeTonneau\LeTonneauEngine::class)->continueAfterReveal($room->id, $s['revealSeq']);
}

it('fait avancer le tonneau de la somme des choix et retire une vie là où il s’arrête', function () {
    [$room, $users] = tonneauRoom(3);
    $s     = tonneauState($room);
    $seats = tonneauSeats($room);
    expect($s['phase'])->toBe('choosing')->and($s['round'])->toBe(1);

    // choix : +1, +1, 0 → 2 crans
    foreach ($users as $i => $u) {
        Sanctum::actingAs($u);
        test()->postJson("/api/rooms/{$room->id}/le-tonneau/choose", ['value' => $i < 2 ? 1 : 0])->assertOk();
    }
    $s      = tonneauState($room);
    $start  = array_search($s['reveal']['startId'], $seats, true);
    $target = $seats[($start + 2) % 3];
    expect($s['phase'])->toBe('reveal')
        ->and($s['reveal']['steps'])->toBe(2)
        ->and($s['reveal']['targetId'])->toBe($target)
        ->and($s['lives'][$target])->toBe(2);
    Event::assertDispatched(KegExploded::class);
});

it('repart de là où le tonneau a explosé, ou du joueur suivant si la cible est éliminée', function () {
    [$room, $users] = tonneauRoom(3, lives: 2);
    $seats = tonneauSeats($room);
    $playAll = function (int $value) use ($room, $users) {
        foreach ($users as $u) {
            Sanctum::actingAs($u);
            test()->postJson("/api/rooms/{$room->id}/le-tonneau/choose", ['value' => $value])->assertOk();
        }
    };

    // manche 1 : tout le monde 0 → explose devant le porteur, qui garde 1 vie
    $holder = tonneauState($room)['kegPlayerId'];
    $playAll(0);
    expect(tonneauState($room)['reveal']['targetId'])->toBe($holder);
    tonneauNextRound($room);
    expect(tonneauState($room)['kegPlayerId'])->toBe($holder);

    // manche 2 : encore 0 → le porteur est éliminé, le tonneau passe au suivant à sa gauche
    $playAll(0);
    expect(tonneauState($room)['reveal']['eliminated'])->toBeTrue();
    tonneauNextRound($room);
    $next = $seats[(array_search($holder, $seats, true) + 1) % 3];
    expect(tonneauState($room)['kegPlayerId'])->toBe($next)
        ->and(tonneauState($room)['round'])->toBe(3);
});

it('refuse un 2e choix et garde les choix secrets dans /state', function () {
    [$room, $users] = tonneauRoom(3);
    Sanctum::actingAs($users[0]);
    test()->postJson("/api/rooms/{$room->id}/le-tonneau/choose", ['value' => 1])->assertOk();
    test()->postJson("/api/rooms/{$room->id}/le-tonneau/choose", ['value' => 0])->assertStatus(400);

    Sanctum::actingAs($users[1]);
    $view = test()->getJson("/api/rooms/{$room->code}/state")->json('state');
    expect($view['chosen'])->toBe([(string) $users[0]->id])
        ->and($view['myChoice'])->toBeNull();
});

it('à la fin du temps, l’IA choisit pour les retardataires', function () {
    [$room, $users] = tonneauRoom(2);
    Sanctum::actingAs($users[0]);
    test()->postJson("/api/rooms/{$room->id}/le-tonneau/choose", ['value' => 1])->assertOk();
    $s = tonneauState($room);
    test()->travelTo(\Illuminate\Support\Carbon::createFromTimestampMs($s['turnDeadline'] + 10));
    app(\App\Games\LeTonneau\LeTonneauEngine::class)->autoPlay($room->id, $s['turnSeq']);
    expect(tonneauState($room)['phase'])->toBe('reveal');
});

it('joue une partie complète jusqu’au dernier survivant', function () {
    [$room, $users] = tonneauRoom(3, 1);
    for ($guard = 0; $guard < 10 && Room::find($room->id)->status->value !== 'finished'; $guard++) {
        $s = tonneauState($room);
        foreach ($users as $u) {
            if (empty($s['out'][(string) $u->id])) {
                Sanctum::actingAs($u);
                test()->postJson("/api/rooms/{$room->id}/le-tonneau/choose", ['value' => random_int(0, 1)])->assertOk();
            }
        }
        tonneauNextRound($room);
    }
    expect(Room::find($room->id)->status->value)->toBe('finished');
    Event::assertDispatched(GameOver::class);
});
