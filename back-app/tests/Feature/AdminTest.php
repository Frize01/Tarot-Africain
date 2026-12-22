<?php

// Administration (/api/admin/*), réservée aux admins : succès (et ce qu'ils donnent), titres, cosmétiques, joueurs.
// Helpers (makeUsers, as_…) : TarotGameFlowTest.php

use App\Rewards\RewardCatalog;
use App\Models\{Achievement, Game, Title, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\GameRewardsForTest;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['games.rewards.tarot_africain' => GameRewardsForTest::class]); // le Tarot n'a plus de succès pour l'instant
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
    $this->postJson('/api/admin/achievements', ['label' => 'X'])->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/admin/titles')->assertUnauthorized();
});

/** Ce que donne un succès (remplace titres et cosmétiques). */
function setRewards($test, Achievement|int $achievement, array $titleIds, array $cosmeticIds = [])
{
    $id = $achievement instanceof Achievement ? $achievement->id : $achievement;

    return $test->putJson("/api/admin/achievements/{$id}/rewards", ['title_ids' => $titleIds, 'cosmetic_ids' => $cosmeticIds]);
}

it('ne garde que les succès et titres retenus, avec ce qu\'ils donnent', function () {
    as_(admin());
    $titles = collect($this->getJson('/api/admin/titles')->assertOk()->json())->keyBy('code');
    expect($titles->keys()->sort()->values()->all())->toBe(['beta_tester', 'legend', 'veteran'])
        ->and($titles['veteran']['achievements'][0]['label'])->toBe('Vétéran')
        ->and($titles['legend']['label'])->toBe('Légende vivante')
        ->and($titles['beta_tester']['label'])->toBe("L'Immortel")
        ->and($titles['beta_tester']['effect'])->toBe('flame')
        ->and($titles['beta_tester']['achievements'][0]['custom'])->toBeTrue();

    $list = collect($this->getJson('/api/admin/achievements')->assertOk()->json())->keyBy('code');
    expect($list['ta_metronome']['game']['slug'])->toBe('tarot_africain')
        ->and($list['ta_metronome']['titles'])->toBe([])
        ->and($list['ta_metronome']['goal'])->toBe(50)
        ->and($list['ta_metronome']['custom'])->toBeFalse()
        ->and($list['first_win']['game'])->toBeNull()
        ->and($list['first_win']['titles'])->toBe([])
        ->and(collect($list['veteran']['cosmetics'])->pluck('code')->all())->toBe(['hat.hautdeforme'])
        ->and(collect($list['regular']['cosmetics'])->pluck('code')->all())->toBe(['color.pourpre']) // repris d'Invincible
        ->and($list->keys()->intersect(['first_game', 'invincible', 'ta_grace'])->all())->toBe([])
        ->and($list['special_beta_tester']['custom'])->toBeTrue()
        // blasons : emblème dessiné et rang
        ->and([$list['first_win']['icon'], $list['first_win']['tier']])->toBe(['flame', 'bronze'])
        ->and([$list['special_beta_tester']['icon'], $list['special_beta_tester']['tier']])->toBe(['phoenix', 'mythic']);

    $this->postJson('/api/admin/achievements', ['label' => 'X', 'tier' => 'platine'])->assertStatus(422);

    // texte d'un succès du code : seulement dans le code
    $this->patchJson("/api/admin/achievements/{$list['first_win']['id']}", ['label' => 'X'])->assertStatus(422);
    $this->deleteJson("/api/admin/achievements/{$list['first_win']['id']}")->assertStatus(422);
});

it('crée un succès spécial qui donne un titre, l\'attribue, le retire puis le supprime', function () {
    $admin = admin();
    [$bob] = makeUsers(1);
    $bob->forceFill(['firstname' => 'Bobette', 'email' => 'bobette@test.local'])->save();
    $guest = User::create(['firstname' => 'Bobinvité', 'lastname' => '', 'email' => 'g@guest.local', 'password' => 'x', 'is_guest' => true]);

    as_($admin);
    $title = $this->postJson('/api/admin/titles', ['label' => 'Pirate des mers'])->assertCreated()->json();
    $this->patchJson("/api/admin/titles/{$title['id']}", ['label' => 'Pirate des sept mers'])
        ->assertOk()->assertJsonPath('label', 'Pirate des sept mers');

    $special = $this->postJson('/api/admin/achievements', ['label' => 'Pirate', 'description' => 'Événement de juin'])
        ->assertCreated()->assertJsonPath('custom', true)->assertJsonPath('icon', 'medal')->assertJsonPath('tier', null)->json();
    $this->patchJson("/api/admin/achievements/{$special['id']}", ['label' => 'Pirate', 'description' => 'Événement de juin 2027', 'icon' => '🏴‍☠️'])
        ->assertOk()->assertJsonPath('description', 'Événement de juin 2027');
    setRewards($this, $special['id'], [$title['id']])->assertOk()->assertJsonPath('titles.0.label', 'Pirate des sept mers');

    // recherche : joueurs inscrits seulement
    $found = collect($this->getJson('/api/admin/players?q=bob')->assertOk()->json());
    expect($found->pluck('id')->all())->toBe([$bob->id]);

    $this->postJson("/api/admin/achievements/{$special['id']}/holders", ['user_id' => $guest->id])->assertStatus(422);
    $this->postJson("/api/admin/achievements/{$special['id']}/holders", ['user_id' => $bob->id])
        ->assertOk()->assertJsonPath('0.id', $bob->id);
    $this->getJson("/api/admin/titles/{$title['id']}/holders")->assertOk()->assertJsonPath('0.id', $bob->id)->assertJsonPath('0.active', false);

    // le joueur a le titre et peut l'afficher ; le succès spécial apparaît dans sa liste
    as_($bob);
    $rewards = $this->getJson('/api/me/achievements')->assertOk();
    $mine    = collect($rewards->json('titles'))->firstWhere('id', $title['id']);
    expect($mine['earned'])->toBeTrue()->and($mine['label'])->toBe('Pirate des sept mers')
        ->and(collect($rewards->json('achievements'))->pluck('label'))->toContain('Pirate');
    $this->putJson('/api/me/title', ['title_id' => $title['id']])->assertOk();

    // retirer le succès retire le titre (et le titre affiché)
    as_($admin);
    $this->getJson("/api/admin/titles/{$title['id']}/holders")->assertJsonPath('0.active', true);
    $this->deleteJson("/api/admin/achievements/{$special['id']}/holders/{$bob->id}")->assertOk()->assertJsonCount(0);
    expect($bob->fresh()->active_title_id)->toBeNull();

    // supprimer le succès spécial ; le titre reste (sans succès qui le donne)
    $this->deleteJson("/api/admin/achievements/{$special['id']}")->assertNoContent();
    expect(Achievement::find($special['id']))->toBeNull();
    $this->getJson("/api/admin/titles/{$title['id']}")->assertOk()->assertJsonPath('achievements', []);
    $this->deleteJson("/api/admin/titles/{$title['id']}")->assertNoContent();
    expect(Title::find($title['id']))->toBeNull();
});

it('ajoute un titre à un succès : ceux qui l\'ont déjà le reçoivent, et le perdent si on l\'enlève', function () {
    $admin = admin();
    [$bob] = makeUsers(1);
    as_($admin);
    app(RewardCatalog::class)->ensureSynced();
    $veteran = Achievement::where('code', 'veteran')->firstOrFail();
    $this->postJson("/api/admin/achievements/{$veteran->id}/holders", ['user_id' => $bob->id])->assertOk();

    $title  = $this->postJson('/api/admin/titles', ['label' => 'Ancien'])->json('id');
    $before = $veteran->titles()->pluck('titles.id')->all();
    setRewards($this, $veteran, [...$before, $title])->assertOk()->assertJsonPath('holders', 1);
    expect(Title::whereKey($title)->ownedBy($bob)->exists())->toBeTrue();

    as_($bob);
    $this->putJson('/api/me/title', ['title_id' => $title])->assertOk();

    as_($admin);
    setRewards($this, $veteran, $before)->assertOk();
    expect(Title::whereKey($title)->ownedBy($bob)->exists())->toBeFalse()
        ->and($bob->fresh()->active_title_id)->toBeNull();

    // valeurs inconnues refusées
    setRewards($this, $veteran, [999999])->assertStatus(422);
});

it('donne ou retire le rôle admin en ligne de commande', function () {
    [$u] = makeUsers(1);
    $this->artisan('users:admin', ['email' => $u->email])->assertSuccessful();
    expect($u->fresh()->is_admin)->toBeTrue();
    $this->artisan('users:admin', ['email' => $u->email, '--remove' => true])->assertSuccessful();
    expect($u->fresh()->is_admin)->toBeFalse();
});

it('affiche la fiche d\'un joueur et gère son rôle admin', function () {
    $me = admin();
    [$bob] = makeUsers(1);
    $guest = User::create(['firstname' => 'Invité', 'lastname' => '', 'email' => 'g2@guest.local', 'password' => 'x', 'is_guest' => true]);

    as_($me);
    // sans recherche : les derniers inscrits (pas les invités)
    $ids = collect($this->getJson('/api/admin/players')->assertOk()->json())->pluck('id');
    expect($ids)->toContain($bob->id)->not->toContain($guest->id);

    $beta = Achievement::where('code', 'special_beta_tester')->value('id');
    $this->postJson("/api/admin/achievements/{$beta}/holders", ['user_id' => $bob->id])->assertOk();

    $fiche = $this->getJson("/api/admin/players/{$bob->id}")->assertOk();
    expect($fiche->json('player.id'))->toBe($bob->id)
        ->and($fiche->json('stats.played'))->toBe(0)
        ->and(collect($fiche->json('titles'))->firstWhere('code', 'beta_tester')['earnedAt'])->not->toBeNull()
        ->and(collect($fiche->json('titles'))->firstWhere('code', 'veteran')['earnedAt'])->toBeNull()
        ->and(collect($fiche->json('achievements'))->firstWhere('code', 'ta_untouchable')['label'])->toBe('Intouchable'); // l'admin voit les secrets
    $this->getJson("/api/admin/players/{$guest->id}")->assertNotFound();

    $this->patchJson("/api/admin/players/{$bob->id}", ['is_admin' => true])->assertOk()->assertJsonPath('isAdmin', true);
    expect($bob->fresh()->is_admin)->toBeTrue();
    $this->patchJson("/api/admin/players/{$me->id}", ['is_admin' => false])->assertStatus(422);
});

it('gère les effets des titres et les renvoie partout', function () {
    $admin = admin();
    as_($admin);

    $this->getJson('/api/admin/title-effects')->assertOk()->assertJsonPath('0.key', 'shimmer');

    $this->postJson('/api/admin/titles', ['label' => 'Étoile', 'effect' => 'fireworks'])->assertStatus(422);
    $id = $this->postJson('/api/admin/titles', ['label' => 'Étoile', 'effect' => 'shimmer'])->assertCreated()->json('id');
    $this->patchJson("/api/admin/titles/{$id}", ['label' => 'Étoile'])->assertOk()->assertJsonPath('effect', null);
    $this->patchJson("/api/admin/titles/{$id}", ['label' => 'Étoile', 'effect' => 'shimmer'])->assertOk();
    // un titre venu du code se modifie aussi
    $veteran = Title::where('code', 'veteran')->value('id');
    $this->patchJson("/api/admin/titles/{$veteran}", ['label' => 'Vieux briscard'])->assertOk();
    app(RewardCatalog::class)->sync();
    expect(Title::find($veteran)->label)->toBe('Vieux briscard');

    // le joueur le voit avec son effet (Mon compte)
    $special = $this->postJson('/api/admin/achievements', ['label' => 'Étoile'])->json('id');
    setRewards($this, $special, [$id])->assertOk();
    $this->postJson("/api/admin/achievements/{$special}/holders", ['user_id' => $admin->id])->assertOk();
    $mine = collect($this->getJson('/api/me/achievements')->json('titles'))->firstWhere('id', $id);
    expect($mine['effect'])->toBe('shimmer');
});

it('liste les cosmétiques : gratuits, ou donnés par des succès', function () {
    as_(admin());
    $bob   = makeUsers(2)[1];
    $items = collect($this->getJson('/api/admin/cosmetics')->assertOk()->json())->keyBy('code');
    expect($items['hat.feutre']['source'])->toBe('free')
        ->and($items['hat.hautdeforme']['source'])->toBe('achievement')
        ->and($items['hat.hautdeforme']['achievements'][0]['label'])->toBe('Vétéran');

    // un succès qui donne aussi l'or
    $legend = Achievement::where('code', 'legend')->firstOrFail();
    $first  = Achievement::where('code', 'first_win')->firstOrFail();
    setRewards($this, $first, [], [$items['color.or']['id']])->assertOk()->assertJsonPath('cosmetics.0.code', 'color.or');
    $this->postJson("/api/admin/achievements/{$first->id}/holders", ['user_id' => $bob->id])->assertOk();

    $this->getJson("/api/admin/cosmetics/{$items['color.or']['id']}")->assertOk()->assertJsonPath('holders', 1)
        ->assertJsonCount(2, 'achievements');
    $this->getJson("/api/admin/cosmetics/{$items['color.or']['id']}/holders")->assertOk()->assertJsonPath('0.id', $bob->id);
    $card = collect($this->getJson("/api/admin/players/{$bob->id}")->json('cosmetics'))->keyBy('code');
    expect($card['color.or']['via'])->toBe(['Baptême du feu'])
        ->and($card['hat.hautdeforme']['via'])->toBe([])
        ->and($card)->not->toHaveKey('hat.feutre');
    expect($legend->cosmetics()->pluck('code')->all())->toBe(['color.or']);
});

it("réinitialise le mot de passe d'un joueur à « password »", function () {
    [$bob] = makeUsers(1);
    $guest = User::create(['firstname' => 'Invité', 'lastname' => '', 'email' => 'g3@guest.local', 'password' => 'x', 'is_guest' => true]);

    as_($bob);
    $this->postJson("/api/admin/players/{$bob->id}/reset-password")->assertForbidden();

    as_(admin());
    $this->postJson("/api/admin/players/{$bob->id}/reset-password")->assertNoContent();
    expect(\Illuminate\Support\Facades\Hash::check('password', $bob->fresh()->password))->toBeTrue();
    $this->postJson("/api/admin/players/{$guest->id}/reset-password")->assertNotFound();
});

it("crédite et retire des pièces d'or depuis la fiche joueur, avec un motif, jamais sous zéro", function () {
    $admin  = admin();
    $player = makeUsers(1)[0];
    as_($admin);

    $gold = $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => 50, 'note' => 'Compensation bug'])->assertOk()->json();
    expect($gold['balance'])->toBe(50)
        ->and($gold['transactions'][0])->toMatchArray(['amount' => 50, 'balance' => 50, 'reason' => 'admin', 'note' => 'Compensation bug', 'admin' => 'P1 T']);

    $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => -80, 'note' => 'Erreur'])->assertStatus(422);
    $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => 0, 'note' => 'x'])->assertStatus(422);
    $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => -20])->assertStatus(422);   // motif obligatoire
    $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => -20, 'note' => 'Retrait'])->assertOk();

    $sheet = $this->getJson("/api/admin/players/{$player->id}")->assertOk()->json('gold');
    expect($sheet['balance'])->toBe(30)
        ->and($sheet['dailyCap'])->toBe(120)
        ->and($sheet['today'])->toBe(0)                 // les ajustements ne comptent pas dans le plafond
        ->and($sheet['transactions'])->toHaveCount(2)
        ->and($sheet['transactions'][0]['amount'])->toBe(-20);

    // gros montants acceptés, jusqu'au solde maximal
    $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => 3_000_000, 'note' => 'Gros crédit'])->assertOk();
    $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => \App\Gold\GoldWallet::MAX_BALANCE, 'note' => 'Trop'])
        ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Solde maximal'));
    expect($player->fresh()->gold)->toBe(3_000_030);

    as_($player);
    $this->postJson("/api/admin/players/{$player->id}/gold", ['amount' => 1000, 'note' => 'triche'])->assertForbidden();
});
