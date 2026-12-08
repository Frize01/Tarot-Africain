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

## Succès et titres

Dans [GeneralRewards.php](back-app/app/Rewards/GeneralRewards.php) (tous les jeux) ou
[TarotRewards.php](back-app/app/Games/TarotAfricain/TarotRewards.php) :

```php
// succès (+ titre optionnel)
Achievement::make('ta_tricks_500', 'Château de plis')->icon('🏰')
    ->description('Remporter 500 plis')
    ->when(Condition::counter('tarot_africain', 'tricksWon', 500))
    ->unlocks(Title::make('ta_tricks_500', 'Le Bâtisseur')),

// titre seul, dans titles()
Title::make('pioneer', 'Pionnier')->description('Joueur de la première heure')->manual(),
```

Le `code` ne doit plus changer une fois en prod. Les autres conditions sont dans [Condition.php](back-app/app/Rewards/Condition.php).

**Effet sur un titre** (un au plus) : `Title::make(…)->effect(TitleEffect::Shimmer)`. Liste des effets :
[TitleEffect.php](back-app/app/Rewards/TitleEffect.php) (noms) et [src/rewards/effects/](front-app/src/rewards/effects/) (rendu : un fichier `<clé>.css` par effet).

```bash
# vérifier et attribuer les succès et titres aux joueurs existants
docker exec tarot-backend-prod php artisan stats:rebuild
```

## Personnalisation du personnage

Un fichier par catégorie dans [Cosmetics/Catalog/](back-app/app/Cosmetics/Catalog/) (chapeaux, couleurs…) :

```php
Cosmetic::make('hat', 'feutre', 'Feutre'),                                   // gratuit
Cosmetic::make('hat', 'hautdeforme', 'Haut-de-forme')->unlockedBy('veteran'), // code d'un succès
Cosmetic::color('or', 'Or', '#d4a72c', ['hat', 'outfit', 'accent'])->manual(), // attribué à la main
```

**Ajouter un cosmétique** (ex. un chapeau `melon`) :

1. Back : une ligne dans la catégorie, ici [Hats.php](back-app/app/Cosmetics/Catalog/Hats.php).
2. Front, [characters.ts](front-app/src/core/three/characters.ts) : la valeur dans le type (`Hat`) et dans la liste (`HAT_OPTIONS`).
3. Front, [avatar.ts](front-app/src/core/three/avatar.ts) : sa forme 3D (un `case 'melon':` dans le `switch` de sa catégorie ; pour un chapeau, sa hauteur dans `hatH`).

Une couleur : étapes 1 (dans [Colors.php](back-app/app/Cosmetics/Catalog/Colors.php)) et 2 seulement (ajouter le `#hex` aux palettes `*_COLORS` concernées).
Le code (`hat.melon`) ne doit plus changer une fois en prod. Vérifier le rendu : `/dev/3d?mode=persos&varier=hat`.

```bash
docker exec tarot-backend-prod php artisan cosmetics:grant moi@mail.fr color.or   # ou cosmetics:revoke
```

## Administration (`/admin`)

Premier admin : `docker exec tarot-backend-prod php artisan users:admin moi@mail.fr`, puis bouton « Admin » dans le menu.

- **Titres** : créer / modifier / supprimer des titres attribués à la main, attribuer ou retirer n'importe quel titre.
- **Succès** : attribuer ou retirer (son titre suit).
- **Cosmétiques** : voir comment chacun s'obtient, attribuer ou retirer ceux qui ne sont pas gratuits.
- **Joueurs** : fiche (stats, titres, succès, cosmétiques, parties) et accès admin.

Le texte des succès, titres et cosmétiques du code se modifie uniquement dans le code.
