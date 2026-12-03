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

Tout est dans [app/Rewards/](back-app/app/Rewards/) (API) et [src/rewards/](front-app/src/rewards/) (front).
Le **code** déclare les conditions, la base se met à jour toute seule ; le **texte** des titres et
l'**attribution à la main** se gèrent dans l'administration.

**Ajouter un succès** : dans [GeneralRewards.php](back-app/app/Rewards/GeneralRewards.php) (tous les jeux)
ou dans la liste du jeu, ex. [TarotRewards.php](back-app/app/Games/TarotAfricain/TarotRewards.php) :

```php
Achievement::make('ta_tricks_500', 'Château de plis')->icon('🏰')
    ->description('Remporter 500 plis')
    ->when(Condition::counter('tarot_africain', 'tricksWon', 500))   // objectif chiffré
    ->unlocks(Title::make('ta_tricks_500', 'Le Bâtisseur')),          // optionnel : titre débloqué
```

- Conditions ([Condition.php](back-app/app/Rewards/Condition.php)) : `total('wins', 25)`, `bestStreak(3)`,
  `gameTotal($jeu, 'wins', 10)`, `counter($jeu, 'tricksWon', 500)`, `onGame(fn (FinishedGame $g) => …)`
  (sur la partie qui vient de finir), `manual()` (à la main).
- `->hidden()` : succès secret (son titre aussi).
- `code` est unique et ne doit plus changer une fois en prod ; le reste peut changer.
- Nouvelle statistique ? La calculer dans [TarotSummary.php](back-app/app/Games/TarotAfricain/TarotSummary.php)
  (`$stats`), et l'ajouter à `'counters'` si elle doit se cumuler d'une partie à l'autre.
- Après déploiement, optionnel, pour l'attribuer à ceux qui le méritent déjà :
  `docker exec tarot-backend-prod php artisan stats:rebuild`

**Titre sans succès** : dans `titles()` de la même classe.

```php
Title::make('pioneer', 'Pionnier')->description('Joueur de la première heure')->manual(),
Title::make('double', 'Doublé')->when(Condition::gameTotal('tarot_africain', 'wins', 2)),
```

À la main : depuis l'administration, ou `php artisan titles:grant joueur@mail.fr pioneer` (`titles:revoke` pour le retirer).

**Nouveau jeu** : une classe qui implémente `RewardSet`, déclarée dans `config/games.php` (`'rewards'`).

**Front** : tout s'importe depuis `@/rewards` — `useMyRewards()` (mes succès / titres, changer de titre),
`TitleBadge` (un titre sous un pseudo), `TitlePicker` (choix du titre), `AchievementShowcase` (aperçu + « voir tout »),
`AchievementGrid`, `UnlockedRewards` (écran de fin). L'API renvoie partout le même format
(`TitleResource`, `AchievementResource`).

## Administration (`/admin`)

Réservée aux comptes admin. Donner (ou retirer avec `--remove`) le rôle :

```bash
docker exec tarot-backend-prod php artisan users:admin moi@mail.fr
```

Un bouton « Admin » apparaît alors dans le menu. Onglet **Titres** :

- modifier le nom / la description / le secret d'un titre : la base a ensuite le dernier mot, le code n'écrase plus
  ce texte (« Texte d'origine » pour revenir à celui du code) ;
- créer un titre attribué à la main (sans code), le supprimer ;
- attribuer / retirer un titre à un joueur (recherche par prénom, nom ou email).

Règle : tout ce qui a une **condition** se déclare dans le code ; le **texte** et l'**attribution à la main** se gèrent dans l'administration.
