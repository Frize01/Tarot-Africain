<?php

// Administration (/api/admin/*), réservée aux admins : titres, succès, joueurs.
// Helpers (makeUsers, as_…) : TarotGameFlowTest.php

use App\Rewards\RewardCatalog;
use App\Models\{Game, Title, User};
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Game::create([
        'name' => 'Tarot Africain', 'slug' => 'tarot_africain',
        'min_players' => 3, 'max_players' => 5, 'url' => '/tarot_africain', 'description' => 'test',
    ]);
});

function admin(): User
{
    $u = makeUsers(1)[0];
    $u->forceFill(['is_admin' => true])->save();

    return $u;
}

it("refuse l'administration aux joueurs qui ne sont pas admin", function () {
    as_(makeUsers(1)[0]);
    $this->getJson('/api/admin/titles')->assertForbidden();
    $this->postJson('/api/admin/titles', ['label' => 'Pirate'])->assertForbidden();
    $this->getJson('/api/admin/players?q=P1')->assertForbidden();
    $this->getJson('/api/admin/achievements')->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/admin/titles')->assertUnauthorized();
});

it('modifie le texte d\'un titre du code sans que la synchronisation l\'écrase, et peut le remettre', function () {
    as_(admin());
    $titles = collect($this->getJson('/api/admin/titles')->assertOk()->json())->keyBy('code');
    expect($titles['beta_tester']['label'])->toBe("L'Immortel")->and($titles['beta_tester']['source'])->toBe('code')
        ->and($titles['regular']['source'])->toBe('achievement')->and($titles['regular']['achievement']['label'])->toBe('Habitué');

    $id = $titles['regular']['id'];
    $this->patchJson("/api/admin/titles/{$id}", ['label' => 'Pilier du comptoir', 'hidden' => false])
        ->assertOk()->assertJsonPath('edited', true);

    app(RewardCatalog::class)->sync(); // ex. déploiement suivant
    expect(Title::find($id)->label)->toBe('Pilier du comptoir');

    $this->postJson("/api/admin/titles/{$id}/reset")->assertOk()
        ->assertJsonPath('label', 'Habitué de la table')->assertJsonPath('edited', false);
});

it('crée un titre attribué à la main, le donne, le retire puis le supprime', function () {
    $admin = admin();
    [$bob] = makeUsers(1);
    $bob->forceFill(['firstname' => 'Bobette', 'email' => 'bobette@test.local'])->save();
    $guest = User::create(['firstname' => 'Bobinvité', 'lastname' => '', 'email' => 'g@guest.local', 'password' => 'x', 'is_guest' => true]);

    as_($admin);
    $title = $this->postJson('/api/admin/titles', ['label' => 'Pirate des mers', 'description' => 'Événement de juin'])
        ->assertCreated()->assertJsonPath('source', 'custom')->json();

    // recherche : joueurs inscrits seulement
    $found = collect($this->getJson('/api/admin/players?q=bob')->assertOk()->json());
    expect($found->pluck('id')->all())->toBe([$bob->id]);

    $this->postJson("/api/admin/titles/{$title['id']}/holders", ['user_id' => $guest->id])->assertStatus(422);
    $this->postJson("/api/admin/titles/{$title['id']}/holders", ['user_id' => $bob->id])
        ->assertOk()->assertJsonPath('0.id', $bob->id);

    // le joueur le voit et peut l'afficher
    as_($bob);
    $mine = collect($this->getJson('/api/me/achievements')->json('titles'))->firstWhere('id', $title['id']);
    expect($mine['earned'])->toBeTrue()->and($mine['label'])->toBe('Pirate des mers');
    $this->putJson('/api/me/title', ['title_id' => $title['id']])->assertOk();

    as_($admin);
    $this->deleteJson("/api/admin/titles/{$title['id']}/holders/{$bob->id}")->assertOk()->assertJsonCount(0);
    expect($bob->fresh()->active_title_id)->toBeNull();

    $this->deleteJson("/api/admin/titles/{$title['id']}")->assertNoContent();
    expect(Title::find($title['id']))->toBeNull();
    // un titre du code ne se supprime pas
    $this->deleteJson('/api/admin/titles/' . Title::where('code', 'beta_tester')->value('id'))->assertStatus(422);
});

it('donne ou retire le rôle admin en ligne de commande', function () {
    [$u] = makeUsers(1);
    $this->artisan('users:admin', ['email' => $u->email])->assertSuccessful();
    expect($u->fresh()->is_admin)->toBeTrue();
    $this->artisan('users:admin', ['email' => $u->email, '--remove' => true])->assertSuccessful();
    expect($u->fresh()->is_admin)->toBeFalse();
});

it("modifie le texte d'un succès sans que la synchronisation l'écrase, et peut le remettre", function () {
    as_(admin());
    $list = collect($this->getJson('/api/admin/achievements')->assertOk()->json())->keyBy('code');
    expect($list['ta_metronome']['game']['slug'])->toBe('tarot_africain')
        ->and($list['ta_metronome']['title']['label'])->toBe('Le Métronome')
        ->and($list['ta_metronome']['goal'])->toBe(50);

    $id = $list['first_win']['id'];
    $this->patchJson("/api/admin/achievements/{$id}", ['label' => 'Première victoire', 'description' => 'Gagner une partie', 'icon' => '🥳'])
        ->assertOk()->assertJsonPath('edited', true)->assertJsonPath('icon', '🥳');

    app(RewardCatalog::class)->sync();
    expect(\App\Models\Achievement::find($id)->label)->toBe('Première victoire');

    $this->postJson("/api/admin/achievements/{$id}/reset")->assertOk()
        ->assertJsonPath('label', 'Baptême du feu')->assertJsonPath('icon', '🏆')->assertJsonPath('edited', false);
});

it('affiche la fiche d\'un joueur et gère son rôle admin', function () {
    $me = admin();
    [$bob] = makeUsers(1);
    $guest = User::create(['firstname' => 'Invité', 'lastname' => '', 'email' => 'g2@guest.local', 'password' => 'x', 'is_guest' => true]);

    as_($me);
    // sans recherche : les derniers inscrits (pas les invités)
    $ids = collect($this->getJson('/api/admin/players')->assertOk()->json())->pluck('id');
    expect($ids)->toContain($bob->id)->not->toContain($guest->id);

    app(RewardCatalog::class)->ensureSynced();
    $beta = Title::where('code', 'beta_tester')->value('id');
    $this->postJson("/api/admin/titles/{$beta}/holders", ['user_id' => $bob->id])->assertOk();

    $fiche = $this->getJson("/api/admin/players/{$bob->id}")->assertOk();
    expect($fiche->json('player.id'))->toBe($bob->id)
        ->and($fiche->json('stats.played'))->toBe(0)
        ->and(collect($fiche->json('titles'))->firstWhere('code', 'beta_tester')['earnedAt'])->not->toBeNull()
        ->and(collect($fiche->json('achievements'))->firstWhere('code', 'ta_untouchable')['label'])->toBe('Intouchable'); // l'admin voit les secrets
    $this->getJson("/api/admin/players/{$guest->id}")->assertNotFound();

    $this->patchJson("/api/admin/players/{$bob->id}", ['is_admin' => true])->assertOk()->assertJsonPath('isAdmin', true);
    expect($bob->fresh()->is_admin)->toBeTrue();
    $this->patchJson("/api/admin/players/{$me->id}", ['is_admin' => false])->assertStatus(422);
});
