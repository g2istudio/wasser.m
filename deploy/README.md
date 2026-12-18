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

## Parsing agent (worker)

The site queues crawl jobs (admin → *Agent & Preise → Quellen*, schedule every
15 min). The worker in `Dockerfile.agent` takes jobs through the signed API,
runs `scripts/agent-runtime/wasser_agent.py`, publishes ready product cards and
reports logs back (admin → *Agent-Jobs*). New products arrive with status
`review`; changes to published products arrive as drafts with a diff
(admin → *Agent-Änderungen*); price changes are applied directly and recorded
in the price history.

1. In `.env.docker` set `WASSER_IMPORT_API_KEY` and `WASSER_IMPORT_API_SECRET`
   (random strings), then redeploy.
2. `cp .env.agent.example .env.agent` and fill the same key/secret plus
   `BRAVE_SEARCH_API_KEY`, `FIRECRAWL_API_KEY`, `GEMINI_API_KEY`.
3. `docker compose --env-file .env.docker --profile agent up -d --build agent`

The worker and the `tools` service use the host network because Docker bridge
containers on the Beget host have no outbound HTTP.

## Local images

    docker compose --env-file .env.docker run --rm tools php artisan wasser:localize-images

## E-mail (price alerts)

Price alerts use double opt-in. Set `MAIL_MAILER=smtp` and `MAIL_HOST`,
`MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` in
`.env.docker`; with the default `log` mailer mails only go to the log.
