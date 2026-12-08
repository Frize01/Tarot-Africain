<?php

// Inscription : un invité connecté qui s'inscrit garde son compte (pièces, historique) ;
// un visiteur sans session obtient un nouveau compte.

use App\Gold\GoldWallet;
use App\Models\{GoldTransaction, User};
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// requêtes « du front » (Sanctum stateful) : sinon pas de session et register/login plantent
beforeEach(function () {
    config(['sanctum.stateful' => ['front.test']]);
    $this->withHeader('Referer', 'http://front.test/');
});

function registerPayload(array $over = []): array
{
    return $over + ['firstname' => 'Alice', 'lastname' => 'Martin', 'email' => 'alice@example.com', 'password' => 'motdepasse'];
}

it("transforme le compte invité en compte inscrit : mêmes id, pièces et registre", function () {
    $guest = User::create(['firstname' => 'Ali', 'is_guest' => true]);
    app(GoldWallet::class)->adjust($guest, 42);

    $res = $this->actingAs($guest)->postJson('/api/register', registerPayload())->assertCreated();

    expect($res->json('user.id'))->toBe($guest->id)
        ->and($res->json('user.is_guest'))->toBeFalse()
        ->and($res->json('user.gold'))->toBe(42)
        ->and(User::count())->toBe(1);

    $user = $guest->fresh();
    expect($user->is_guest)->toBeFalse()
        ->and($user->firstname)->toBe('Alice')
        ->and($user->email)->toBe('alice@example.com')
        ->and($user->gold)->toBe(42)
        ->and(GoldTransaction::where('user_id', $guest->id)->count())->toBe(1);

    // il peut ensuite se connecter avec ses identifiants
    auth()->guard('web')->logout();
    $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => 'motdepasse'])
        ->assertOk()->assertJsonPath('user.id', $guest->id);
});

it('crée un nouveau compte quand personne n\'est connecté', function () {
    $this->postJson('/api/register', registerPayload())->assertCreated()->assertJsonPath('user.gold', 0);

    expect(User::sole()->is_guest)->toBeFalse();
});

it('ne touche pas au compte déjà inscrit qui est connecté', function () {
    $member = User::create(['firstname' => 'Bob', 'lastname' => 'X', 'email' => 'bob@example.com', 'password' => 'secret123']);

    $this->actingAs($member)->postJson('/api/register', registerPayload())->assertCreated();

    expect(User::count())->toBe(2)
        ->and($member->fresh()->email)->toBe('bob@example.com');
});

it("refuse l'inscription d'un invité avec un email déjà pris, sans modifier l'invité", function () {
    User::create(['firstname' => 'Bob', 'lastname' => 'X', 'email' => 'alice@example.com', 'password' => 'secret123']);
    $guest = User::create(['firstname' => 'Ali', 'is_guest' => true]);

    $this->actingAs($guest)->postJson('/api/register', registerPayload())->assertUnprocessable();

    expect($guest->fresh()->is_guest)->toBeTrue();
});
