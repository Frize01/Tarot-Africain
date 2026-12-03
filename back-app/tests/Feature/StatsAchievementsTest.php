<?php

// Compteurs par joueur (player_stats), succès et titres — communs à tous les jeux, testés sur le Tarot.
// Helpers (makeUsers, as_…) : TarotGameFlowTest.php

use App\Game\Events\GameOver;
use App\Game\Support\GameResults;
use App\Games\TarotAfricain\Events\{AllPlayersAnnounced, CardPlayed, DealerSet, RoundScored, TrickResolved};
use App\Models\{Game, PlayerStat, Room, User};
use App\Rewards\{Condition, FinishedGame, RewardCatalog, RewardSet, Title};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Event};

uses(RefreshDatabase::class);

beforeEach(function () {
    Event::fake([DealerSet::class, AllPlayersAnnounced::class, CardPlayed::class, TrickResolved::class, RoundScored::class, GameOver::class]);

    $GLOBALS['gameId'] = Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ])->id;
});

/**
 * Enregistre une partie terminée avec un bilan minimal.
 * $players : [[User, isWinner, counters = [], final = 3, stats = []], …] (rang 1 pour les gagnants, 2 sinon)
 */
function finishGameFor(array $players): Room
{
    $room = Room::create(['code' => strtoupper(\Illuminate\Support\Str::random(6)), 'status' => 'finished', 'game_id' => $GLOBALS['gameId']]);
    $rankings = $summaryPlayers = [];
    foreach ($players as $k => [$user, $win, $counters, $final, $stats]) {
        $room->players()->attach($user->id, ['position' => $k, 'is_host' => $k === 0]);
        $rankings[]       = ['userId' => (string) $user->id, 'rank' => $win ? 1 : 2, 'isWinner' => $win, 'score' => $final];
        $summaryPlayers[] = ['id' => (string) $user->id, 'name' => $user->firstname, 'final' => $final,
            'lives' => [5, $final], 'stats' => $stats, 'counters' => $counters];
    }
    app(GameResults::class)->record($room->id, $rankings, ['rounds' => 1, 'players' => $summaryPlayers]);

    return $room;
}

function p(User $u, bool $win, array $counters = [], int $final = 3, array $stats = []): array
{
    return [$u, $win, $counters, $final, $stats];
}

it('met à jour les compteurs une seule fois par partie (victoires, séries, cumuls du jeu)', function () {
    [$a, $b] = makeUsers(2);
    finishGameFor([p($a, true, ['zeroBidsMade' => 2, 'tricksWon' => 5]), p($b, false, ['tricksWon' => 1])]);
    $room = finishGameFor([p($a, true, ['zeroBidsMade' => 1]), p($b, false)]);
    finishGameFor([p($a, false, ['tricksWon' => 3]), p($b, true)]);
    // une partie déjà enregistrée n'est pas recomptée
    app(GameResults::class)->record($room->id, [['userId' => (string) $a->id, 'rank' => 1, 'isWinner' => true]]);

    $sa = PlayerStat::where('user_id', $a->id)->first();
    expect($sa->played)->toBe(3)->and($sa->wins)->toBe(2)
        ->and($sa->best_streak)->toBe(2)->and($sa->current_streak)->toBe(0)
        ->and($sa->counter('zeroBidsMade'))->toBe(3)->and($sa->counter('tricksWon'))->toBe(8);
    expect(PlayerStat::where('user_id', $b->id)->first()->current_streak)->toBe(1);
});

it('attribue les succès aux joueurs inscrits seulement, avec leur titre', function () {
    [$a, $b] = makeUsers(2);
    $guest = User::create(['firstname' => 'Invité', 'lastname' => '', 'email' => uniqid('g') . '@guest.local', 'password' => 'x', 'is_guest' => true]);

    // 10 annonces de 0 réussies d'un coup → « Roi du néant » + son titre ; victoire à 1 vie → « Sur le fil »
    $room = finishGameFor([
        p($a, true, ['zeroBidsMade' => 10], 1),
        p($b, false),
        p($guest, true, ['zeroBidsMade' => 10], 1),
    ]);

    $codes = fn (User $u) => DB::table('user_achievements')->join('achievements', 'achievements.id', '=', 'achievement_id')
        ->where('user_id', $u->id)->pluck('code')->sort()->values()->all();
    expect($codes($a))->toBe(['first_game', 'first_win', 'ta_thread', 'ta_zero'])
        ->and($codes($b))->toBe(['first_game'])
        ->and($codes($guest))->toBe([]);

    // l'écran de fin montre les succès obtenus pendant la partie
    as_($a);
    $unlocked = collect($this->getJson("/api/rooms/{$room->id}/summary")->assertOk()->json('unlocked.achievements'));
    expect($unlocked->pluck('code')->sort()->values()->all())->toBe(['first_game', 'first_win', 'ta_thread', 'ta_zero'])
        ->and($unlocked->firstWhere('code', 'ta_zero')['title']['label'])->toBe('Amateur de zéros')
        ->and($unlocked->firstWhere('code', 'first_game')['title'])->toBeNull();

    // titres : on ne peut choisir qu'un titre obtenu
    $list    = $this->getJson('/api/me/achievements')->assertOk()->json();
    $earned  = collect($list['titles'])->firstWhere('label', 'Amateur de zéros');
    $locked  = collect($list['titles'])->firstWhere('label', 'Vétéran');
    expect($earned['earned'])->toBeTrue()->and($locked['earned'])->toBeFalse();

    $this->putJson('/api/me/title', ['title_id' => $locked['id']])->assertForbidden();
    $this->putJson('/api/me/title', ['title_id' => $earned['id']])->assertOk()->assertJsonPath('activeTitleId', $earned['id']);
    expect($a->fresh()->active_title_id)->toBe($earned['id']);

    // le titre apparaît au classement
    $this->getJson('/api/games/tarot_africain/leaderboard')->assertOk()
        ->assertJsonPath('0.name', $a->firstname)->assertJsonPath('0.title.label', 'Amateur de zéros');

    $this->putJson('/api/me/title', ['title_id' => null])->assertOk();
    expect($a->fresh()->active_title_id)->toBeNull();
});

it('affiche la progression des succès chiffrés et cache les succès secrets', function () {
    [$a, $b] = makeUsers(2);
    foreach (range(1, 4) as $_) {
        finishGameFor([p($a, false, ['perfectRounds' => 3]), p($b, true)]);
    }

    as_($a);
    $list = collect($this->getJson('/api/me/achievements')->assertOk()->json('achievements'))->keyBy('code');
    expect($list['regular']['progress'])->toBe(['current' => 4, 'goal' => 10])
        ->and($list['ta_metronome']['progress'])->toBe(['current' => 12, 'goal' => 50])
        ->and($list['first_game']['earnedAt'])->not->toBeNull()
        ->and($list['first_game']['progress'])->toBeNull()
        ->and($list['ta_untouchable']['label'])->toBe('Succès secret')
        ->and($list['ta_untouchable']['game']['slug'])->toBe('tarot_africain')
        ->and($list['first_game']['game'])->toBeNull();

    // le secret est révélé une fois obtenu (victoire sans perdre de vie, au moins 3 manches)
    finishGameFor([p($a, true, [], 5, ['roundsPlayed' => 4, 'livesLost' => 0]), p($b, false)]);
    $list = collect($this->getJson('/api/me/achievements')->json('achievements'))->keyBy('code');
    expect($list['ta_untouchable']['label'])->toBe('Intouchable')->and($list['ta_untouchable']['earnedAt'])->not->toBeNull();
});

it('reconstruit les compteurs et les succès à partir de l\'historique (stats:rebuild)', function () {
    [$a, $b] = makeUsers(2);
    $this->travelTo(now()->subDays(3));
    finishGameFor([p($a, true, ['zeroBidsMade' => 6]), p($b, false)]);
    $this->travelBack();
    finishGameFor([p($a, true, ['zeroBidsMade' => 6]), p($b, false)]);
    $before = PlayerStat::orderBy('id')->get(['user_id', 'played', 'wins', 'best_streak', 'counters'])->toArray();

    // compteurs et succès perdus (ex. avant leur mise en place) → tout est rejoué
    DB::table('player_stats')->delete();
    DB::table('user_achievements')->delete();
    $this->artisan('stats:rebuild')->assertSuccessful();

    expect(PlayerStat::orderBy('id')->get(['user_id', 'played', 'wins', 'best_streak', 'counters'])->toArray())->toEqual($before);
    // date d'obtention = date de la partie où il a été obtenu
    $firstWin = DB::table('user_achievements')->join('achievements', 'achievements.id', '=', 'achievement_id')
        ->where('user_id', $a->id)->where('code', 'first_win')->value('earned_at');
    $zero = DB::table('user_achievements')->join('achievements', 'achievements.id', '=', 'achievement_id')
        ->where('user_id', $a->id)->where('code', 'ta_zero')->value('earned_at');
    expect(\Illuminate\Support\Carbon::parse($firstWin)->lt(now()->subDays(2)))->toBeTrue()
        ->and(\Illuminate\Support\Carbon::parse($zero)->gt(now()->subDay()))->toBeTrue();
});

/** Titres seuls (sans succès) pour les tests : condition chiffrée, attribution à la main, secret. */
class StandaloneTitlesForTest implements RewardSet
{
    public function achievements(): array
    {
        return [];
    }

    public function titles(): array
    {
        return [
            Title::make('t_double', 'Doublé')->description('Gagner 2 parties de Tarot')
                ->when(Condition::gameTotal('tarot_africain', 'wins', 2)),
            Title::make('t_pioneer', 'Pionnier')->description('Joueur de la première heure')->manual(),
            Title::make('t_secret', 'Ombre')->hidden()
                ->when(Condition::onGame(fn (FinishedGame $g) => $g->players >= 5)),
        ];
    }
}

it('refuse un catalogue où un code est déclaré deux fois', function () {
    config(['games.rewards.tarot_africain' => DuplicateCodesForTest::class]);
    expect(fn () => app(RewardCatalog::class)->titles())->toThrow(LogicException::class, 'regular');
});

/** Un titre seul qui reprend le code du titre d'un succès commun. */
class DuplicateCodesForTest implements RewardSet
{
    public function achievements(): array
    {
        return [];
    }

    public function titles(): array
    {
        return [Title::make('regular', 'Doublon')];
    }
}

it('gère les titres sans succès : par condition, attribués à la main, secrets', function () {
    config(['games.rewards.tarot_africain' => StandaloneTitlesForTest::class]);
    [$a, $b] = makeUsers(2);

    finishGameFor([p($a, true), p($b, false)]);
    $room = finishGameFor([p($a, true), p($b, false)]); // 2e victoire → « Doublé »

    as_($a);
    $unlocked = collect($this->getJson("/api/rooms/{$room->id}/summary")->assertOk()->json('unlocked.titles'));
    expect($unlocked->firstWhere('code', 't_double')['label'])->toBe('Doublé');

    $titles = collect($this->getJson('/api/me/achievements')->assertOk()->json('titles'))->keyBy('label');
    expect($titles['Doublé']['earned'])->toBeTrue()
        ->and($titles['Pionnier']['earned'])->toBeFalse()
        ->and($titles['Pionnier']['hint'])->toBe('Joueur de la première heure')
        ->and($titles['Doublé']['hint'])->toBe('Gagner 2 parties de Tarot')
        ->and($titles['???']['hint'])->toBe('Titre secret')
        ->and($titles->has('Ombre'))->toBeFalse()   // secret : nom caché
        ->and($titles->has('???'))->toBeTrue();

    // attribution à la main, puis retrait (le titre affiché est enlevé avec)
    $this->artisan('titles:grant', ['email' => $a->email, 'code' => 't_pioneer'])->assertSuccessful();
    $pioneer = collect($this->getJson('/api/me/achievements')->json('titles'))->firstWhere('label', 'Pionnier');
    expect($pioneer['earned'])->toBeTrue();
    $this->putJson('/api/me/title', ['title_id' => $pioneer['id']])->assertOk();

    $this->artisan('titles:revoke', ['email' => $a->email, 'code' => 't_pioneer'])->assertSuccessful();
    expect($a->fresh()->active_title_id)->toBeNull();
    $this->putJson('/api/me/title', ['title_id' => $pioneer['id']])->assertForbidden();
});

it("affiche les succès d'un joueur qui n'a encore joué aucune partie", function () {
    as_(makeUsers(1)[0]);
    $list = collect($this->getJson('/api/me/achievements')->assertOk()->json('achievements'))->keyBy('code');
    expect($list['ta_metronome']['progress'])->toBe(['current' => 0, 'goal' => 50]);
});
