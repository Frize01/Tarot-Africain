<?php

// Apparence du personnage 3D (PUT /api/me/look), renvoyée avec le compte et avec les joueurs d'une room.
// Helpers (makeUsers, as_) : TarotGameFlowTest.php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function sampleLook(array $over = []): array
{
    return array_merge([
        'skin' => 'fonce', 'hair' => 'afro', 'hairColor' => '#17110D', 'hat' => 'kufi',
        'hatColor' => '#1f5c45', 'hatBand' => '#c9a24a', 'beard' => 'bouc', 'mustache' => true,
        'glasses' => 'rondes', 'coat' => '#2a3550', 'shirt' => '#f2eee6', 'buttons' => null,
        'neck' => 'collier', 'neckColor' => '#a3262a', 'build' => 1.12, 'mood' => 'smile',
    ], $over);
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
    $this->putJson('/api/me/look', ['look' => sampleLook(['build' => 3])])->assertUnprocessable();
    $look = sampleLook();
    unset($look['mood']);
    $this->putJson('/api/me/look', ['look' => $look])->assertUnprocessable();
});

it('refuse les visiteurs non connectés', function () {
    $this->putJson('/api/me/look', ['look' => sampleLook()])->assertUnauthorized();
});
