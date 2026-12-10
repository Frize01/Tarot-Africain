# Supervision des logs (Grafana + Loki + Alloy)

Stack séparée de l'application. Alloy lit les logs de **tous** les conteneurs Docker via le socket,
Loki les stocke (30 j), Grafana est l'interface. Grafana n'écoute que sur `127.0.0.1` : on y accède
par **tunnel SSH**, jamais en public.

## Démarrer / mettre à jour (sur le VPS)

```bash
cd /opt/observability
# mot de passe admin Grafana (une seule fois) : écrit dans .env, non versionné
docker compose -f docker-compose.observability.yml up -d
```

## Y accéder depuis ton Mac (tunnel SSH)

```bash
ssh -i ~/.ssh/ta_vps_ed25519 -N -L 3000:127.0.0.1:3000 root@180.149.199.35
```
Puis ouvre http://localhost:3000 — login `admin` + le mot de passe du `.env` (`GRAFANA_ADMIN_PASSWORD`).

Dans Grafana : **Explore** → source **Loki** → requête `{{container="tarot-backend-prod"}}` (ou
`{{job="docker"}}` pour tout). Les alertes se créent dans **Alerting**.

## Logs applicatifs Laravel

Pour que les logs Laravel (et pas seulement la sortie des conteneurs) arrivent dans Loki, l'app doit
écrire sur `stderr`. Dans `back-app/.env` :
```
LOG_STACK=stderr,daily
```
(`stderr` → capté par Docker → Alloy → Loki ; `daily` garde un fichier tournant en secours.)
Puis `docker compose -f docker-compose.prod.yml restart backend queue scheduler reverb`.
