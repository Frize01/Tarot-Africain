<?php

// Apparence du personnage 3D (PUT /api/me/look) et catalogue des éléments (GET /api/cosmetics).
// Helpers (makeUsers, as_) : TarotGameFlowTest.php

use App\Models\{Achievement, User};
use App\Rewards\RewardCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function sampleLook(array $over = []): array
{
    return array_merge([
        'skin' => 'fonce', 'hair' => 'afro', 'hairColor' => '#17110D', 'hat' => 'kufi',
        'hatColor' => '#1f5a46', 'hatBand' => '#c9a24a', 'beard' => 'bouc', 'mustache' => true,
        'glasses' => 'rondes', 'coat' => '#1f2c45', 'shirt' => '#f2eee6', 'buttons' => null,
        'neck' => 'collier', 'neckColor' => '#a3262a', 'build' => 1.12, 'mood' => 'smile',
    ], $over);
}

function earn(User $user, string $achievement): void
{
    app(RewardCatalog::class)->ensureSynced();
    $user->achievements()->attach(Achievement::where('code', $achievement)->value('id'), ['earned_at' => now()]);
}

it("enregistre le look du joueur et le renvoie avec son compte", function () {
    $u = makeUsers(1)[0];
    as_($u);

    $this->putJson('/api/me/look', ['look' => sampleLook(['extra' => 'ignoré'])])
        ->assertOk()
        ->assertJsonPath('look.hairColor', '#17110d')
        ->assertJsonPath('look.buttons', null)
        ->assertJsonMissingPath('look.extra');

    expect(User::find($u->id)->look['hat'])->toBe('kufi');
    $this->getJson('/api/user')->assertJsonPath('user.look.skin', 'fonce');
});

it('refuse un look incomplet ou avec des valeurs inconnues', function () {
    as_(makeUsers(1)[0]);

    $this->putJson('/api/me/look', ['look' => sampleLook(['hat' => 'couronne'])])->assertUnprocessable();
    $this->putJson('/api/me/look', ['look' => sampleLook(['coat' => 'red'])])->assertUnprocessable();
    // couleur existante mais pas dans cette palette (une couleur de cheveux sur la veste)
    $this->putJson('/api/me/look', ['look' => sampleLook(['coat' => '#d9b56a'])])->assertJsonValidationErrors('look.coat');
    $this->putJson('/api/me/look', ['look' => sampleLook(['build' => 3])])->assertUnprocessable();
    $look = sampleLook();
    unset($look['mood']);
    $this->putJson('/api/me/look', ['look' => $look])->assertJsonValidationErrors('look.mood');
});

it('refuse les visiteurs non connectés', function () {
    $this->putJson('/api/me/look', ['look' => sampleLook()])->assertUnauthorized();
});

it("refuse un élément verrouillé, l'accepte une fois le succès obtenu", function () {
    $u = makeUsers(1)[0];
    as_($u);

    $this->putJson('/api/me/look', ['look' => sampleLook(['hat' => 'hautdeforme'])])
        ->assertJsonValidationErrors(['look.hat' => "pas encore débloqué"]);
    $this->putJson('/api/me/look', ['look' => sampleLook(['coat' => '#d4a72c'])])->assertJsonValidationErrors('look.coat');

    earn($u, 'veteran');
    $this->putJson('/api/me/look', ['look' => sampleLook(['hat' => 'hautdeforme'])])->assertOk();
    $this->putJson('/api/me/look', ['look' => sampleLook(['coat' => '#d4a72c'])])->assertJsonValidationErrors('look.coat');
});

it("débloque un élément donné par un succès spécial attribué à la main", function () {
    $u = makeUsers(1)[0];
    as_($u);
    app(\App\Cosmetics\CosmeticCatalog::class)->ensureSynced();
    $special = \App\Models\Achievement::create(['code' => 'special_or', 'label' => 'Doré', 'description' => 'Cadeau', 'custom' => true]);
    $special->cosmetics()->attach(\App\Models\Cosmetic::where('code', 'color.or')->value('id'));

    $this->artisan('achievements:grant', ['email' => $u->email, 'code' => 'special_or'])->assertSuccessful();
    $this->putJson('/api/me/look', ['look' => sampleLook(['coat' => '#d4a72c', 'hatBand' => '#d4a72c'])])->assertOk();

    $this->artisan('achievements:revoke', ['email' => $u->email, 'code' => 'special_or'])->assertSuccessful();
    $this->putJson('/api/me/look', ['look' => sampleLook(['coat' => '#d4a72c'])])->assertUnprocessable();
});

it('liste le catalogue avec les verrous du joueur et comment les débloquer', function () {
    $items = collect($this->getJson('/api/cosmetics')->assertOk()->json('items'))->keyBy('code');
    expect($items['hat.feutre']['locked'])->toBeFalse()
        ->and($items['hat.hautdeforme']['locked'])->toBeTrue()
        ->and($items['hat.hautdeforme']['hint'])->toContain('Vétéran')
        ->and($items['build.large']['value'])->toBe(1.12)
        ->and($items['color.or']['palettes'])->toBe(['hat', 'outfit', 'accent'])
        ->and($items->every(fn ($i) => !str_starts_with($i['code'], 'skin.') || !$i['locked']))->toBeTrue();

    $u = makeUsers(1)[0];
    earn($u, 'veteran');
    as_($u);
    $items = collect($this->getJson('/api/cosmetics')->assertOk()->json('items'))->keyBy('code');
    expect($items['hat.hautdeforme']['locked'])->toBeFalse()
        ->and($items['hat.hautdeforme'])->not->toHaveKey('hint');
});
