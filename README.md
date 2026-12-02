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