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

## Ajouter un succès (et son titre)

Tout se fait dans le code, la base se met à jour toute seule :

1. Ajouter une entrée dans [GeneralAchievements.php](back-app/app/Achievements/GeneralAchievements.php) (tous les jeux)
   ou dans la classe du jeu, ex. [TarotAchievements.php](back-app/app/Games/TarotAfricain/TarotAchievements.php) :

   ```php
   [
       'code' => 'ta_tricks_500', 'icon' => '🏰', 'label' => 'Château de plis',
       'description' => 'Remporter 500 plis',
       'goal' => 500, 'progress' => $counter('tricksWon'),   // objectif chiffré (compteurs player_stats)
       // ou : 'check' => fn (FinishedGame $g) => $g->isWinner && …, // condition sur une partie
       'title' => 'Le Bâtisseur',                             // optionnel : titre débloqué
       // 'hidden' => true,                                   // optionnel : succès secret
   ],
   ```

   `code` est unique et ne doit plus changer une fois en prod ; le reste peut être modifié à tout moment.
2. Besoin d'une nouvelle statistique ? La calculer dans [TarotSummary.php](back-app/app/Games/TarotAfricain/TarotSummary.php)
   (`$stats`), et l'ajouter à `'counters'` si elle doit se cumuler d'une partie à l'autre.
3. Déployer. Optionnel, pour l'attribuer aux joueurs qui le méritent déjà :
   `docker exec tarot-backend-prod php artisan stats:rebuild`

**Titre sans succès** : dans la méthode `titles()` de la même classe.

```php
['code' => 'pioneer', 'label' => 'Pionnier', 'description' => 'Joueur de la première heure'],
```

Avec `goal` + `progress` ou `check` (comme un succès), il s'obtient tout seul ; sans condition, il s'attribue à la main
depuis l'administration (ci-dessous), ou en ligne de commande :
`php artisan titles:grant joueur@mail.fr pioneer` (et `titles:revoke` pour le retirer).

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
