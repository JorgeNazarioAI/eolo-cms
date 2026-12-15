# Docker deployment

How to run Eolo CMS with Docker Compose. This does not replace
[`DEPLOYMENT-SECURITY.md`](DEPLOYMENT-SECURITY.md) (in Spanish): in production you
still need HTTPS, your own passwords and backups.

## Requirements

- Docker Engine 24+ with the `docker compose` plugin (v2).
- Git or the release ZIP.

## Files

| File | Purpose |
|---|---|
| `Dockerfile` | PHP 8.3 + Apache image with the CMS extensions. |
| `docker-compose.yml` | `web`, `db` (MySQL 8.4) and `worker` (cron) services. |
| `.dockerignore` | Keeps secrets, uploads and logs out of the image. |
| `.env.example` | Variables template (copied to `.env`). |

## 1. Configuration

```bash
cp .env.example .env
nano .env    # MySQL passwords and port
```

Create the persistent folders and give them to the Apache user
(`www-data`, uid 33):

```bash
mkdir -p keys uploads/thumbs storage/cache storage/logs storage/backups storage/templates
sudo chown -R 33:33 config uploads storage keys
```

- `config/`, `uploads/` and `storage/` are mounted as volumes: data survives
  rebuilding the image.
- `keys/` holds the CMS encryption key (`encryption.key`). **Include it in your
  backups**: encrypted data cannot be decrypted without it.

## 2. Start

```bash
docker compose up -d --build
docker compose ps          # db should be "healthy"
docker compose logs -f web
```

Open `http://localhost:8080/eolo-setup/` and use in the installer:

> The installer is protected (Layer 2): before opening it, create the empty file
> `config/install.enable` (`touch config/install.enable`). It is removed
> automatically when finished and `/eolo-setup/` then returns 404.

- Host: `db`
- User / password / database: the ones in `.env`
- URL: `http://localhost:8080`

When done, make sure `config/config.php` contains
`define('URLROOT', 'http://localhost:8080');` (restart `web` if you change it).

## 3. Healthchecks

The compose file defines two automatic checks:

| Service | Check | Frequency |
|---|---|---|
| `db` | `mysqladmin ping` | every 10 s |
| `web` | `curl http://localhost/health` | every 30 s |

- They add no noticeable load: small probes inside the container.
- `web` only starts once `db` is `healthy` (`depends_on: service_healthy`).
- To see the status:

```bash
docker compose ps
docker inspect --format '{{.State.Health.Status}}' eolo-db-1
docker inspect --format '{{.State.Health.Status}}' eolo-web-1
```

If a healthcheck keeps failing, `restart: unless-stopped` restarts the
container. You can disable them by removing the `healthcheck` block.

## 4. Video (optional ffmpeg)

Uploaded video transcoding uses `ffmpeg`, which is **not** installed by default
(it adds ~250 MB to the image). To enable it:

```bash
# option A: in .env
WITH_FFMPEG=1
docker compose up -d --build

# option B: one-off
docker compose build --build-arg WITH_FFMPEG=1
```

Verify:

```bash
docker compose exec web ffmpeg -version
docker compose exec web php bin/transcode_worker.php   # prints usage without arguments
tail -f storage/logs/transcode.log
```

Without ffmpeg images still work (GD) but videos end up with
`processing_status = failed`. Only enable it if you upload videos.

## 5. HTTPS with a reverse proxy (recommended, not included)

The compose file publishes port `8080` over HTTP. In production put a TLS proxy
in front (Caddy is the simplest):

```caddyfile
example.com {
    reverse_proxy 127.0.0.1:8080
}
```

Recommended changes then:

1. In `docker-compose.yml`, publish on loopback only:
   `ports: ["127.0.0.1:8080:80"]`.
2. In `config/config.php`, `URLROOT` = `https://example.com`.
3. Open ports 80/443 of the proxy, not 8080.

## 6. Backups and upgrades

```bash
# database
docker compose exec db mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" eolo > backup.sql

# files + key (from the host)
tar czf eolo-files-$(date +%F).tgz config uploads storage keys
```

Upgrade to a new release:

```bash
# replace the code with the new ZIP, keeping the volumes
docker compose up -d --build
# run pending migrations if the release ships them
docker compose exec web php database/migrate_media_variants.php
```

## 7. Common problems

| Symptom | Cause / fix |
|---|---|
| Login fails and the log says "No se pudo proteger el directorio privado de cifrado" | `EOLO_ENCRYPTION_KEY_DIR` is not outside the docroot, or `keys/` is not writable by uid 33. |
| Permission errors when uploading media | `sudo chown -R 33:33 uploads storage config` |
| Odd redirects after login | `URLROOT` in `config.php` does not match the real URL. |
| "Access denied" connecting to the database | `.env` password ≠ `DB_PASS` in `config.php`. |
| The ZIP uploads but nothing else works | `vendor/` is missing from the image: rebuild with `docker compose build --no-cache`. |

Useful logs:

```bash
docker compose logs -f web
tail -f storage/logs/app.log
```
