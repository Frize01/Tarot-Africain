# Coucou ^^'

## Mise à jour de la prod (API + front)

À lancer sur le VPS, en root, depuis n'importe où :

```bash
set -e
cd /opt/tarot-africain
git pull

# ---------- API (Laravel : backend, reverb, queue, scheduler) ----------
docker compose -f docker-compose.prod.yml build backend        # image à jour (Dockerfile / entrypoint)
docker compose -f docker-compose.prod.yml up -d                # (re)crée les conteneurs si besoin
docker exec tarot-backend-prod composer install --no-interaction --prefer-dist
docker exec tarot-backend-prod php artisan migrate --force
docker exec tarot-backend-prod php artisan optimize:clear
docker compose -f docker-compose.prod.yml restart backend reverb queue scheduler   # recharge le code PHP

# ---------- Front (build dans dist-new, bascule seulement si le build réussit) ----------
cd front-app
rm -rf dist-new
docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npm ci --no-audit --no-fund && npm run build-only -- --outDir dist-new"
rm -rf dist-old && mv dist dist-old && mv dist-new dist
cd ..

# ---------- Vérifications ----------
docker ps --format '{{.Names}}\t{{.Status}}'
curl -s -o /dev/null -w "API /api/user : %{http_code} (attendu 401)\n" https://tarot.tom-bury.fr/api/user
grep -o '<title>[^<]*</title>' front-app/dist/index.html
```

- Ne pas faire Ctrl+C pendant le build du front : il peut rester plusieurs minutes sans rien afficher.
- Si le build échoue, `set -e` arrête le script et l'ancien `dist` reste en ligne.
- Retour au front précédent : `cd /opt/tarot-africain/front-app && rm -rf dist && mv dist-old dist`
- Caddy n'a pas besoin d'être redémarré.