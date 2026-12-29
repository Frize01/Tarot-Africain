<?php

// Boutique : achat d'un élément (POST /api/shop/purchases), possession, vitrine (GET /api/cosmetics).
// Helpers (makeUsers, as_) : TarotGameFlowTest.php ; sampleLook, earn : LookTest.php

use App\Cosmetics\CosmeticCatalog;
use App\Gold\GoldWallet;
use App\Models\{Achievement, Cosmetic, GoldTransaction, User};
use App\Shop\Showcase;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Met un élément en vente. */
function forSale(string $code, int $price): Cosmetic
{
    app(CosmeticCatalog::class)->ensureSynced();
    $c = Cosmetic::where('code', $code)->firstOrFail();
    $c->update(['price' => $price]);

    return $c;
}

function richUser(int $gold): User
{
    $u = makeUsers(1)[0];
    app(GoldWallet::class)->adjust($u, $gold);

    return $u->fresh();
}

it("vend un élément : débite le solde, l'écrit au registre, et le joueur le possède", function () {
    forSale('hat.beret', 300);
    $u = richUser(500);
    as_($u);

    $this->getJson('/api/cosmetics')->assertOk()
        ->assertJsonFragment(['code' => 'hat.beret', 'rarity' => 'bronze', 'price' => 300, 'locked' => true, 'hint' => 'En vente à la boutique'])
        ->assertJsonFragment(['code' => 'hat.hautdeforme', 'rarity' => 'gold']);

    $this->postJson('/api/shop/purchases', ['code' => 'hat.beret'])->assertOk()->assertJson(['gold' => 200, 'price' => 300]);

    expect($u->fresh()->gold)->toBe(200);
    expect(GoldTransaction::where('user_id', $u->id)->where('reason', GoldTransaction::PURCHASE)->value('amount'))->toBe(-300);
    $this->getJson('/api/cosmetics')->assertJsonFragment(['code' => 'hat.beret', 'price' => 300, 'locked' => false]);
    // et il peut le porter
    $this->putJson('/api/me/look', ['look' => sampleLook(['hat' => 'beret'])])->assertOk();
});

it("refuse un achat sans assez de pièces, sans rien débiter", function () {
    forSale('hat.beret', 300);
    $u = richUser(100);
    as_($u);

    $this->postJson('/api/shop/purchases', ['code' => 'hat.beret'])->assertStatus(422)
        ->assertJson(['message' => 'Il te manque 200 pièces pour cet article.']);
    expect($u->fresh()->gold)->toBe(100);
});

it("refuse un second achat du même élément", function () {
    forSale('hat.beret', 300);
    $u = richUser(1000);
    as_($u);

    $this->postJson('/api/shop/purchases', ['code' => 'hat.beret'])->assertOk();
    $this->postJson('/api/shop/purchases', ['code' => 'hat.beret'])->assertStatus(422);
    expect($u->fresh()->gold)->toBe(700);
});

it("refuse un élément pas en vente, et un élément déjà gagné par un succès", function () {
    $u = richUser(1000);
    as_($u);
    $this->postJson('/api/shop/purchases', ['code' => 'hat.feutre'])->assertStatus(422);

    $c = forSale('hat.beret', 300);
    app(\App\Rewards\RewardCatalog::class)->ensureSynced();
    $a = Achievement::first();
    $a->cosmetics()->attach($c->id);
    earn($u, $a->code);
    $this->postJson('/api/shop/purchases', ['code' => 'hat.beret'])->assertStatus(422)->assertJson(['message' => 'Tu as déjà cet article.']);
    expect($u->fresh()->gold)->toBe(1000);
});

it("refuse la boutique aux invités", function () {
    forSale('hat.beret', 300);
    $u = richUser(1000);
    $u->forceFill(['is_guest' => true])->save();
    as_($u);

    $this->postJson('/api/shop/purchases', ['code' => 'hat.beret'])->assertStatus(422);
    expect($u->fresh()->gold)->toBe(1000);
});

it("un élément en vente n'est plus gratuit pour ceux qui ne l'ont pas acheté", function () {
    forSale('hat.beret', 300);
    as_(makeUsers(1)[0]);

    $this->putJson('/api/me/look', ['look' => sampleLook(['hat' => 'beret'])])->assertStatus(422);
});

it("tire la même vitrine toute la semaine et la renouvelle le lundi", function () {
    foreach (['hat.beret', 'hat.kufi', 'hat.casquette', 'glasses.rondes', 'beard.bouc', 'neck.collier'] as $i => $code) {
        forSale($code, 100 + $i);
    }
    $show = app(Showcase::class);
    $tue  = $show->current(CarbonImmutable::parse('2027-01-05 10:00', 'Europe/Paris'));
    $sun  = $show->current(CarbonImmutable::parse('2027-01-10 23:30', 'Europe/Paris'));

    expect($tue['featured'])->toHaveCount(Showcase::SIZE)->toBe($sun['featured']);
    expect(CarbonImmutable::parse($tue['renews_at'])->setTimezone('Europe/Paris')->format('Y-m-d H:i'))->toBe('2027-01-11 00:00');
});
