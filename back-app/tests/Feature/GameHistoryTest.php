<?php

// « Mon compte › Parties » : historique paginé, aperçu (places, forme, séries, chiffres du jeu), bilan revu.
// Helpers : makeUsers, as_ (TarotGameFlowTest.php) ; finishGameFor, p (StatsAchievementsTest.php)

use App\Models\{GameResult, GameSummary};
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $GLOBALS['gameId'] = \App\Models\Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ])->id;
});

it("liste mes parties avec adversaires, filtres et pagination", function () {
    [$a, $b, $c] = makeUsers(3);
    finishGameFor([p($a, true), p($b, false)]);
    $old = finishGameFor([p($a, false), p($c, true)]);
    GameResult::where('room_id', $old->id)->update(['finished_at' => now()->subDays(40)]);
    foreach (range(1, 10) as $_) finishGameFor([p($b, true), p($c, false)]); // pas les miennes

    as_($a);
    $res = $this->getJson('/api/me/games')->assertOk();
    expect($res->json('total'))->toBe(2)->and($res->json('games.0.slug'))->toBe('tarot_africain');
    $first = $res->json('data.0');
    expect($first['won'])->toBeTrue()->and($first['hasSummary'])->toBeTrue()
        ->and($first['opponents'])->toBe([['name' => $b->firstname, 'rank' => 2, 'won' => false]]);

    expect($this->getJson('/api/me/games?result=loss')->json('total'))->toBe(1)
        ->and($this->getJson('/api/me/games?period=30')->json('total'))->toBe(1)
        ->and($this->getJson('/api/me/games?game=tarot_africain&result=win')->json('total'))->toBe(1);
    $this->getJson('/api/me/games?period=12')->assertStatus(422);
    expect($this->getJson('/api/me/games?per_page=1')->json('data'))->toHaveCount(1); // aperçu de l'onglet

    as_($b);
    $page2 = $this->getJson('/api/me/games?page=2')->assertOk();
    expect($page2->json('lastPage'))->toBe(2)->and($page2->json('data'))->toHaveCount(1);
});

it("donne la répartition des places, la forme récente, les séries et les chiffres du jeu", function () {
    [$a, $b] = makeUsers(2);
    finishGameFor([p($a, false, ['roundsPlayed' => 4, 'perfectRounds' => 1]), p($b, true)]);
    finishGameFor([p($a, true, ['roundsPlayed' => 4, 'perfectRounds' => 3, 'tricksWon' => 7]), p($b, false)]);
    finishGameFor([p($a, true), p($b, false)]);

    as_($a);
    $all = $this->getJson('/api/me/games/overview')->assertOk();
    expect($all->json('places'))->toBe([['rank' => 1, 'count' => 2], ['rank' => 2, 'count' => 1]])
        ->and(collect($all->json('form'))->pluck('won')->all())->toBe([false, true, true])
        ->and($all->json('currentStreak'))->toBe(2)->and($all->json('bestStreak'))->toBe(2)
        ->and($all->json('highlights'))->toBe([]);

    $tarot = collect($this->getJson('/api/me/games/overview?game=tarot_africain')->json('highlights'))->keyBy('key');
    expect($tarot['accuracy']['value'])->toBe('50 %')->and($tarot['tricks']['value'])->toBe('7');
});

it("rouvre le bilan d'une partie terminée, même après avoir quitté le salon", function () {
    [$a, $b, $c] = makeUsers(3);
    $room = finishGameFor([p($a, true), p($b, false)]);
    $room->players()->detach($a->id);

    as_($a);
    $this->getJson("/api/rooms/{$room->id}/summary")->assertOk()->assertJsonPath("seats.{$b->id}", 1);
    as_($c);
    $this->getJson("/api/rooms/{$room->id}/summary")->assertForbidden();
});
