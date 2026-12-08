# Coucou ^^'

## Mise à jour de la prod (API + front)

Sur le VPS, en root :

```bash
bash /opt/tarot-africain/deploy.sh          # API + front
bash /opt/tarot-africain/deploy.sh api      # API seulement (PHP, migrations, conteneurs)
bash /opt/tarot-africain/deploy.sh front    # front seulement
```

Le script ([deploy.sh](deploy.sh)) récupère le code, reconstruit l'image de l'API, lance les migrations,
redémarre backend / reverb / queue / scheduler, rebuild le front dans `dist-new` puis le bascule en ligne,
et termine par quelques vérifications.

- Ne pas faire Ctrl+C pendant le build du front : il peut rester plusieurs minutes sans rien afficher.
- Si une étape échoue, le script s'arrête et l'ancien `dist` reste en ligne.
- Retour au front précédent : `cd /opt/tarot-africain/front-app && rm -rf dist && mv dist-old dist`
- Caddy n'a pas besoin d'être redémarré.

## Succès, titres et récompenses

Seuls les **succès** s'obtiennent. Ce que chacun donne (titres, cosmétiques) se règle dans l'administration :
un joueur a les titres et cosmétiques de ses succès (ajouter une récompense à un succès la donne aussi à ceux qui l'ont déjà).

Succès à condition : dans [GeneralRewards.php](back-app/app/Rewards/GeneralRewards.php) (tous les jeux) ou
[TarotRewards.php](back-app/app/Games/TarotAfricain/TarotRewards.php) :

```php
Achievement::make('ta_tricks_500', 'Château de plis')->icon('🏰')
    ->description('Remporter 500 plis')
    ->when(Condition::counter('tarot_africain', 'tricksWon', 500)),
```

Le `code` ne doit plus changer une fois en prod. Les autres conditions sont dans [Condition.php](back-app/app/Rewards/Condition.php).
Succès sans condition (bêta-testeurs, événement…) : « succès spécial », créé dans l'administration et attribué à la main.

**Effets des titres** : liste dans [TitleEffect.php](back-app/app/Rewards/TitleEffect.php) (noms) et
[src/rewards/effects/](front-app/src/rewards/effects/) (rendu : un fichier `<clé>.css` par effet) ; choisis dans l'administration.

```bash
# vérifier et attribuer les succès aux joueurs existants
docker exec tarot-backend-prod php artisan stats:rebuild
# attribuer / retirer un succès (ex. un succès spécial)
docker exec tarot-backend-prod php artisan achievements:grant moi@mail.fr special_beta_tester   # ou achievements:revoke
```

## Personnalisation du personnage

Un fichier par catégorie dans [Cosmetics/Catalog/](back-app/app/Cosmetics/Catalog/) (chapeaux, couleurs…) :

```php
Cosmetic::make('hat', 'feutre', 'Feutre'),
Cosmetic::color('or', 'Or', '#d4a72c', ['hat', 'outfit', 'accent']),
```

Un cosmétique est gratuit tant qu'aucun succès ne le donne (administration, page du succès : « Ce succès donne »).

**Ajouter un cosmétique** (ex. un chapeau `melon`) :

1. Back : une ligne dans la catégorie, ici [Hats.php](back-app/app/Cosmetics/Catalog/Hats.php).
2. Front, [characters.ts](front-app/src/core/three/characters.ts) : la valeur dans le type (`Hat`) et dans la liste (`HAT_OPTIONS`).
3. Front, [avatar.ts](front-app/src/core/three/avatar.ts) : sa forme 3D (un `case 'melon':` dans le `switch` de sa catégorie ; pour un chapeau, sa hauteur dans `hatH`).

Une couleur : étapes 1 (dans [Colors.php](back-app/app/Cosmetics/Catalog/Colors.php)) et 2 seulement (ajouter le `#hex` aux palettes `*_COLORS` concernées).
Le code (`hat.melon`) ne doit plus changer une fois en prod. Vérifier le rendu : `/dev/3d?mode=persos&varier=hat`.

## Administration (`/admin`)

Premier admin : `docker exec tarot-backend-prod php artisan users:admin moi@mail.fr`, puis bouton « Admin » dans le menu.

- **Succès** : ce que chacun donne (titres, cosmétiques), attribuer ou retirer ; créer des succès spéciaux.
- **Titres** : créer, renommer, choisir l'effet, supprimer ; voir quels succès les donnent.
- **Cosmétiques** : quels succès les donnent, qui les a.
- **Joueurs** : fiche (stats, succès, titres, cosmétiques, parties) et accès admin.

Le texte et la condition des succès du code, et les cosmétiques, se modifient uniquement dans le code.
