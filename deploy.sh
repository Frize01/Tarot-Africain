#!/usr/bin/env bash
# Mise à jour de la prod (à lancer sur le VPS, en root) :
#   bash deploy.sh          → API + front
#   bash deploy.sh api      → API seulement (code PHP, migrations, conteneurs)
#   bash deploy.sh front    → front seulement (rebuild de dist)
#
# Tout est dans main(), appelée à la toute fin : bash lit ainsi le script en entier
# AVANT de l'exécuter, ce qui évite les comportements bizarres quand `git pull`
# modifie ce fichier pendant qu'il tourne.

main() {
  set -euo pipefail

  local root compose target
  root="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
  compose="docker compose -f docker-compose.prod.yml"
  target="${1:-all}"

  case "$target" in
    all|api|front) ;;
    *) echo "Usage : bash deploy.sh [all|api|front]" >&2; exit 1 ;;
  esac

  step() { printf '\n\033[1;33m==> %s\033[0m\n' "$*"; }

  cd "$root"
  step "Récupération du code"
  git pull --ff-only

  if [[ "$target" != "front" ]]; then
    step "API : image Docker"
    $compose build backend
    $compose up -d

    step "API : dépendances, migrations, caches"
    docker exec tarot-backend-prod composer install --no-interaction --prefer-dist
    docker exec tarot-backend-prod php artisan migrate --force
    docker exec tarot-backend-prod php artisan optimize:clear

    step "API : redémarrage (Reverb, queue et scheduler gardent l'ancien code en mémoire sinon)"
    $compose restart backend reverb queue scheduler
  fi

  if [[ "$target" != "api" ]]; then
    step "Front : build (plusieurs minutes, ne pas interrompre)"
    cd "$root/front-app"
    rm -rf dist-new
    docker run --rm -v "$PWD":/app -w /app node:22-alpine \
      sh -c "npm ci --no-audit --no-fund && npm run build-only -- --outDir dist-new"

    # Bascule seulement si le build a réussi (sinon set -e a déjà arrêté le script)
    rm -rf dist-old
    if [[ -d dist ]]; then mv dist dist-old; fi
    mv dist-new dist
    cd "$root"
  fi

  step "Vérifications"
  docker ps --format '{{.Names}}\t{{.Status}}' | grep tarot || true
  curl -s -o /dev/null -w "API /api/user : %{http_code} (attendu 401)\n" https://tarot.tom-bury.fr/api/user || true
  grep -o '<title>[^<]*</title>' front-app/dist/index.html || true

  step "Terminé"
  if [[ "$target" != "api" ]]; then
    echo "Retour au front précédent si besoin : cd $root/front-app && rm -rf dist && mv dist-old dist"
  fi
}

main "$@"
exit
