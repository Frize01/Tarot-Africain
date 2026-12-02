# Coucou ^^'

# Pour mettre à jour le site en prod, il faut se connecter sur le serveur et exécuter les commandes suivantes :

```
cd /opt/tarot-africain
git pull

# 1. Front : même méthode que d'habitude, avec npm ci pour les éventuelles nouvelles dépendances
cd front-app && rm -rf dist && docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npm ci && npm run build-only" && cd ..

# 2. Backend : reconstruire l'image (entrypoint avec scheduler), puis recréer les conteneurs
docker compose -f docker-compose.prod.yml build backend
docker compose -f docker-compose.prod.yml up -d

# 3. Vérifier
docker ps --format '{{.Names}}\t{{.Status}}'      # tarot-scheduler-prod doit apparaître
grep -o '<title>[^<]*</title>\|<link rel="manifest"[^>]*>' front-app/dist/index.html   # "Carte sur table" + UN seul manifeste
curl -s -o /dev/null -w "%{http_code}\n" https://tarot.tom-bury.fr/api/user      # 401
```