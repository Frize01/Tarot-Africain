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

it('liste les titres ; ceux du code ne se modifient pas ici, leur texte vient toujours du code', function () {
    as_(admin());
    $titles = collect($this->getJson('/api/admin/titles')->assertOk()->json())->keyBy('code');
    expect($titles['beta_tester']['label'])->toBe("L'Immortel")->and($titles['beta_tester']['source'])->toBe('code')
        ->and($titles['regular']['source'])->toBe('achievement')->and($titles['regular']['achievement']['label'])->toBe('Habitué');

    $id = $titles['regular']['id'];
    $this->patchJson("/api/admin/titles/{$id}", ['label' => 'Pilier du comptoir'])->assertStatus(422);

    // texte changé en base par un autre moyen : la synchronisation remet celui du code
    Title::whereKey($id)->update(['label' => 'Pilier du comptoir']);
    app(RewardCatalog::class)->sync();
    expect(Title::find($id)->label)->toBe('Habitué de la table');
});

it('crée un titre attribué à la main, le donne, le retire puis le supprime', function () {
    $admin = admin();
    [$bob] = makeUsers(1);
    $bob->forceFill(['firstname' => 'Bobette', 'email' => 'bobette@test.local'])->save();
    $guest = User::create(['firstname' => 'Bobinvité', 'lastname' => '', 'email' => 'g@guest.local', 'password' => 'x', 'is_guest' => true]);

    as_($admin);
    $title = $this->postJson('/api/admin/titles', ['label' => 'Pirate des mers', 'description' => 'Événement de juin'])
        ->assertCreated()->assertJsonPath('source', 'custom')->json();

    $this->patchJson("/api/admin/titles/{$title['id']}", ['label' => 'Pirate des sept mers', 'description' => 'Événement de juin'])
        ->assertOk()->assertJsonPath('label', 'Pirate des sept mers');

    // recherche : joueurs inscrits seulement
    $found = collect($this->getJson('/api/admin/players?q=bob')->assertOk()->json());
    expect($found->pluck('id')->all())->toBe([$bob->id]);

    $this->postJson("/api/admin/titles/{$title['id']}/holders", ['user_id' => $guest->id])->assertStatus(422);
    $this->postJson("/api/admin/titles/{$title['id']}/holders", ['user_id' => $bob->id])
        ->assertOk()->assertJsonPath('0.id', $bob->id);

    // le joueur le voit et peut l'afficher
    as_($bob);
    $mine = collect($this->getJson('/api/me/achievements')->json('titles'))->firstWhere('id', $title['id']);
    expect($mine['earned'])->toBeTrue()->and($mine['label'])->toBe('Pirate des sept mers');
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

it('liste les succès avec leur jeu, leur objectif et leur titre (consultation seulement)', function () {
    as_(admin());
    $list = collect($this->getJson('/api/admin/achievements')->assertOk()->json())->keyBy('code');
    expect($list['ta_metronome']['game']['slug'])->toBe('tarot_africain')
        ->and($list['ta_metronome']['title']['label'])->toBe('Le Métronome')
        ->and($list['ta_metronome']['goal'])->toBe(50)
        ->and($list['first_win']['game'])->toBeNull();

    $this->patchJson("/api/admin/achievements/{$list['first_win']['id']}", ['label' => 'X'])->assertMethodNotAllowed(); // pas de route de modification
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

it('gère les effets des titres : déclarés dans le code, choisis pour un titre créé ici, renvoyés partout', function () {
    $admin = admin();
    as_($admin);

    $this->getJson('/api/admin/title-effects')->assertOk()->assertJsonPath('0.key', 'shimmer');

    // titre du code avec un effet (L'Immortel : flamme)
    $titles = collect($this->getJson('/api/admin/titles')->json())->keyBy('code');
    expect($titles['beta_tester']['effect'])->toBe('flame')->and($titles['regular']['effect'])->toBeNull();

    // titre créé ici : effet au choix, refusé s'il n'existe pas
    $this->postJson('/api/admin/titles', ['label' => 'Étoile', 'effect' => 'fireworks'])->assertStatus(422);
    $id = $this->postJson('/api/admin/titles', ['label' => 'Étoile', 'effect' => 'shimmer'])->assertCreated()->json('id');
    $this->patchJson("/api/admin/titles/{$id}", ['label' => 'Étoile'])->assertOk()->assertJsonPath('effect', null);
    $this->patchJson("/api/admin/titles/{$id}", ['label' => 'Étoile', 'effect' => 'shimmer'])->assertOk();

    // le joueur le voit avec son effet (Mon compte)
    $this->postJson("/api/admin/titles/{$id}/holders", ['user_id' => $admin->id])->assertOk();
    $mine = collect($this->getJson('/api/me/achievements')->json('titles'))->firstWhere('id', $id);
    expect($mine['effect'])->toBe('shimmer');
});

it("attribue et retire un succès à la main, avec son titre", function () {
    as_(admin());
    $bob = makeUsers(2)[1];
    app(RewardCatalog::class)->ensureSynced();
    $veteran = \App\Models\Achievement::where('code', 'veteran')->firstOrFail();

    $this->getJson("/api/admin/achievements/{$veteran->id}")->assertOk()->assertJsonPath('title.label', 'Vétéran');
    $this->postJson("/api/admin/achievements/{$veteran->id}/holders", ['user_id' => $bob->id])
        ->assertOk()->assertJsonPath('0.id', $bob->id);
    expect($bob->titles()->where('code', 'veteran')->exists())->toBeTrue();

    $this->deleteJson("/api/admin/achievements/{$veteran->id}/holders/{$bob->id}")->assertOk()->assertJsonCount(0);
    expect($bob->achievements()->count())->toBe(0)
        ->and($bob->titles()->where('code', 'veteran')->exists())->toBeFalse();
});

it("liste les cosmétiques et attribue à la main ceux qui ne sont pas gratuits", function () {
    as_(admin());
    $bob   = makeUsers(2)[1];
    $items = collect($this->getJson('/api/admin/cosmetics')->assertOk()->json())->keyBy('code');
    expect($items['hat.feutre']['source'])->toBe('free')
        ->and($items['hat.hautdeforme']['source'])->toBe('achievement')
        ->and($items['hat.hautdeforme']['achievement']['label'])->toBe('Vétéran');

    $free = $items['hat.feutre']['id'];
    $this->postJson("/api/admin/cosmetics/{$free}/holders", ['user_id' => $bob->id])->assertStatus(422);

    $or = $items['color.or']['id'];
    $this->postJson("/api/admin/cosmetics/{$or}/holders", ['user_id' => $bob->id])->assertOk()->assertJsonPath('0.id', $bob->id);
    $card = collect($this->getJson("/api/admin/players/{$bob->id}")->json('cosmetics'))->keyBy('code');
    expect($card['color.or']['via'])->toBe('grant')
        ->and($card['hat.hautdeforme']['via'])->toBeNull()
        ->and($card)->not->toHaveKey('hat.feutre');

    $this->deleteJson("/api/admin/cosmetics/{$or}/holders/{$bob->id}")->assertOk()->assertJsonCount(0);
});
