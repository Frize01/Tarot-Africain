<?php

// Pièces d'or (App\Gold\GoldWallet) : registre + solde, plafond du jour, bonus, doublons, retraits.
// Helpers (makeUsers) : TarotGameFlowTest.php

use App\Gold\GoldWallet;
use App\Models\{Game, GoldTransaction, Room, User};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->game = Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ]);
    $this->wallet = app(GoldWallet::class);
    $this->user = makeUsers(1)[0];
});

afterEach(fn () => Carbon::setTestNow());

function goldRoom($test): string
{
    return Room::create(['code' => strtoupper(\Illuminate\Support\Str::random(6)), 'status' => 'finished', 'game_id' => $test->game->id])->id;
}

it('crédite le temps de jeu : registre et solde ensemble', function () {
    $room = goldRoom($this);

    expect($this->wallet->earnPlaytime($this->user, 25, $room))->toBe(25)
        ->and($this->user->gold)->toBe(25)
        ->and($this->user->fresh()->gold)->toBe(25);

    $tx = GoldTransaction::sole();
    expect($tx->amount)->toBe(25)
        ->and($tx->balance)->toBe(25)
        ->and($tx->reason)->toBe(GoldTransaction::PLAYTIME)
        ->and($tx->room_id)->toBe($room);
});

it('plafonne le temps de jeu à 120 pièces par jour', function () {
    expect($this->wallet->earnPlaytime($this->user, 100, goldRoom($this)))->toBe(100)
        ->and($this->wallet->earnPlaytime($this->user, 50, goldRoom($this)))->toBe(20)   // reste 20
        ->and($this->wallet->earnPlaytime($this->user, 10, goldRoom($this)))->toBe(0)    // plafond atteint
        ->and($this->user->fresh()->gold)->toBe(120)
        ->and($this->wallet->remainingToday($this->user))->toBe(0)
        ->and(GoldTransaction::count())->toBe(2);                                        // rien d'écrit à 0
});

it('remet le plafond à zéro à minuit, heure de Paris', function () {
    // 23 h 30 à Paris (hiver : UTC+1)
    Carbon::setTestNow(Carbon::parse('2026-12-08 22:30:00', 'UTC'));
    expect($this->wallet->earnPlaytime($this->user, 120, goldRoom($this)))->toBe(120)
        ->and($this->wallet->earnPlaytime($this->user, 5, goldRoom($this)))->toBe(0);

    // 0 h 10 à Paris le lendemain (encore le 8 en UTC) : nouveau jour
    Carbon::setTestNow(Carbon::parse('2026-12-08 23:10:00', 'UTC'));
    expect($this->wallet->earnPlaytime($this->user, 30, goldRoom($this)))->toBe(30)
        ->and($this->user->fresh()->gold)->toBe(150);
});

it('ne crédite pas deux fois la même partie', function () {
    $room = goldRoom($this);
    $this->wallet->earnPlaytime($this->user, 12, $room);

    expect($this->wallet->earnPlaytime($this->user, 12, $room))->toBe(0)
        ->and($this->user->fresh()->gold)->toBe(12);
});

it('donne le bonus du jour une seule fois, hors plafond', function () {
    $this->wallet->earnPlaytime($this->user, 120, goldRoom($this));

    expect($this->wallet->grantDailyBonus($this->user, goldRoom($this)))->toBeTrue()
        ->and($this->wallet->grantDailyBonus($this->user, goldRoom($this)))->toBeFalse()
        ->and($this->user->fresh()->gold)->toBe(130)
        ->and($this->wallet->playtimeToday($this->user))->toBe(120);   // le bonus ne compte pas dans le plafond

    // le lendemain, nouveau bonus
    Carbon::setTestNow(now()->addDay());
    expect($this->wallet->grantDailyBonus($this->user, goldRoom($this)))->toBeTrue()
        ->and($this->user->fresh()->gold)->toBe(140);
});

it('ajuste à la main, sans jamais passer sous zéro', function () {
    $admin = makeUsers(1)[0];

    $tx = $this->wallet->adjust($this->user, 50, $admin, 'Compensation bug');
    expect($tx->reason)->toBe(GoldTransaction::ADMIN)
        ->and($tx->admin_id)->toBe($admin->id)
        ->and($tx->note)->toBe('Compensation bug')
        ->and($tx->balance)->toBe(50);

    $this->wallet->adjust($this->user, -20);
    expect($this->user->fresh()->gold)->toBe(30);

    expect(fn () => $this->wallet->adjust($this->user, -31))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->wallet->adjust($this->user, 0))->toThrow(InvalidArgumentException::class)
        ->and($this->user->fresh()->gold)->toBe(30)
        ->and(GoldTransaction::count())->toBe(2);
});

it("n'utilise pas les ajustements admin dans le plafond", function () {
    $this->wallet->adjust($this->user, 500);

    expect($this->wallet->earnPlaytime($this->user, 120, goldRoom($this)))->toBe(120)
        ->and($this->user->fresh()->gold)->toBe(620);
});

it('ajuste le solde en ligne de commande', function () {
    $this->artisan('gold:adjust', ['email' => $this->user->email, 'amount' => 40, '--note' => 'test'])
        ->expectsOutputToContain('solde 40')
        ->assertSuccessful();
    $this->artisan('gold:adjust', ['email' => $this->user->email, 'amount' => -100])
        ->expectsOutputToContain('Solde insuffisant')
        ->assertFailed();
    $this->artisan('gold:adjust', ['email' => 'inconnu@test.local', 'amount' => 5])->assertFailed();

    expect($this->user->fresh()->gold)->toBe(40);
});
