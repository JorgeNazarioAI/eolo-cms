# Despliegue con Docker

Guía para ejecutar Eolo CMS con Docker Compose. Nada de esto sustituye a
[`DEPLOYMENT-SECURITY.md`](DEPLOYMENT-SECURITY.md): en producción aplica también
HTTPS, contraseñas propias y backups.

## Requisitos

- Docker Engine 24+ con el plugin `docker compose` (v2).
- Git o el ZIP del release.

## Archivos

| Archivo | Para qué |
|---|---|
| `Dockerfile` | Imagen PHP 8.3 + Apache con las extensiones del CMS. |
| `docker-compose.yml` | Servicios `web`, `db` (MySQL 8.4) y `worker` (cron). |
| `.dockerignore` | Evita meter secretos, uploads y logs en la imagen. |
| `.env.example` | Plantilla de variables (se copia a `.env`). |

## 1. Configuración

```bash
cp .env.example .env
nano .env    # contraseñas de MySQL y puerto
```

Crea las carpetas persistentes y dale permisos al usuario de Apache
(`www-data`, uid 33):

```bash
mkdir -p keys uploads/thumbs storage/cache storage/logs storage/backups storage/templates
sudo chown -R 33:33 config uploads storage keys
```

- `config/`, `uploads/` y `storage/` se montan como volúmenes: los datos
  sobreviven a reconstruir la imagen.
- `keys/` guarda la clave de cifrado del CMS (`encryption.key`). **Inclúyela en
  tus backups**: sin ella no se pueden descifrar datos cifrados.

## 2. Arranque

```bash
docker compose up -d --build
docker compose ps          # db debe estar "healthy"
docker compose logs -f web
```

Abre `http://localhost:8080/eolo-setup/` y en el instalador usa:

> El instalador está protegido (Capa 2): antes de abrirlo crea el archivo vacío
> `config/install.enable` (`touch config/install.enable`). Al terminar se borra
> solo y `/eolo-setup/` pasa a responder 404.

- Host: `db`
- Usuario / contraseña / base de datos: los del `.env`
- URL: `http://localhost:8080`

Al terminar, comprueba que `config/config.php` tiene
`define('URLROOT', 'http://localhost:8080');` (si lo cambias, reinicia `web`).

## 3. Healthchecks

El compose define dos comprobaciones automáticas:

| Servicio | Comprobación | Frecuencia |
|---|---|---|
| `db` | `mysqladmin ping` | cada 10 s |
| `web` | `curl http://localhost/health` | cada 30 s |

- No ralentizan nada: son sondas pequeñas dentro del contenedor.
- `web` solo arranca cuando `db` está `healthy` (`depends_on: service_healthy`).
- Para ver el estado:

```bash
docker compose ps
docker inspect --format '{{.State.Health.Status}}' eolo-db-1
docker inspect --format '{{.State.Health.Status}}' eolo-web-1
```

Si un healthcheck falla repetidamente, `restart: unless-stopped` reinicia el
contenedor. Puedes desactivarlos borrando el bloque `healthcheck` del servicio.

## 4. Vídeo (ffmpeg opcional)

La transcodificación de vídeo subido usa `ffmpeg`, que **no** viene instalado por
defecto (añade ~250 MB a la imagen). Para activarlo:

```bash
# opción A: en .env
WITH_FFMPEG=1
docker compose up -d --build

# opción B: puntual
docker compose build --build-arg WITH_FFMPEG=1
```

Verificar:

```bash
docker compose exec web ffmpeg -version
docker compose exec web php bin/transcode_worker.php   # muestra el uso si falta argumentos
tail -f storage/logs/transcode.log
```

Sin ffmpeg, las imágenes funcionan igual (GD) pero los vídeos quedan con
`processing_status = failed`. Solo actívalo si subes vídeos.

## 5. HTTPS con proxy inverso (recomendado, no incluido)

El compose publica el puerto `8080` en HTTP. En producción pon un proxy con TLS
delante (Caddy es lo más simple):

```caddyfile
ejemplo.com {
    reverse_proxy 127.0.0.1:8080
}
```

Cambios recomendados entonces:

1. En `docker-compose.yml`, publica solo en loopback:
   `ports: ["127.0.0.1:8080:80"]`.
2. En `config/config.php`, `URLROOT` = `https://ejemplo.com`.
3. Abre los puertos 80/443 del proxy, no el 8080.

## 6. Backups y actualización

```bash
# base de datos
docker compose exec db mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" eolo > backup.sql

# archivos + clave (desde el host)
tar czf eolo-files-$(date +%F).tgz config uploads storage keys
```

Actualizar a un release nuevo:

```bash
# sustituye el código por el del ZIP nuevo conservando volúmenes
docker compose up -d --build
# ejecuta las migraciones pendientes si el release las trae
docker compose exec web php database/migrate_media_variants.php
```

## 7. Problemas comunes

| Síntoma | Causa / solución |
|---|---|
| Login no entra y el log dice "No se pudo proteger el directorio privado de cifrado" | `EOLO_ENCRYPTION_KEY_DIR` no está fuera del docroot o `keys/` no es escribible por uid 33. |
| Errores de permisos al subir medios | `sudo chown -R 33:33 uploads storage config` |
| Redirecciones raras tras el login | `URLROOT` en `config.php` no coincide con la URL real. |
| "Access denied" al conectar con la BD | Contraseña del `.env` ≠ `DB_PASS` de `config.php`. |
| El ZIP se sube pero nada más funciona | `vendor/` no está en la imagen: reconstruye con `docker compose build --no-cache`. |

Logs útiles:

```bash
docker compose logs -f web
tail -f storage/logs/app.log
```
