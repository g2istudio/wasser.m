# Deploy

## Docker host (Beget VPS, test environment)

The stack (`docker-compose.yml`) is an isolated compose project `wasser-market`:
its own network and volumes, only `WASSER_HTTP_PORT` (default 8090) is bound on
the host, so services already using 80/443 are not touched.

```bash
curl -fsSL https://raw.githubusercontent.com/g2istudio/wasser.m/laravel/deploy/server-deploy.sh -o /root/wasser-deploy.sh
nohup bash /root/wasser-deploy.sh > /var/log/wasser-deploy.log 2>&1 &
tail -f /var/log/wasser-deploy.log
```

The script clones/updates the `laravel` branch into `/opt/wasser-market`,
creates `.env.docker` with random secrets on the first run, builds the image,
starts MySQL + app + scheduler and runs `php artisan wasser:import-legacy`.
Re-run it to deploy a new version.

Useful commands (in `/opt/wasser-market`):

```bash
docker compose --env-file .env.docker ps
docker compose --env-file .env.docker logs -f app
docker compose --env-file .env.docker exec app php artisan tinker
docker compose --env-file .env.docker down        # stop (data volumes stay)
```
