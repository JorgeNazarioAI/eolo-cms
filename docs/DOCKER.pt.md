# Implantação com Docker

Como executar o Eolo CMS com Docker Compose. Isto não substitui o
[`DEPLOYMENT-SECURITY.md`](DEPLOYMENT-SECURITY.md) (em espanhol): em produção
aplique também HTTPS, senhas próprias e backups.

## Requisitos

- Docker Engine 24+ com o plugin `docker compose` (v2).
- Git ou o ZIP do release.

## Arquivos

| Arquivo | Para quê |
|---|---|
| `Dockerfile` | Imagem PHP 8.3 + Apache com as extensões do CMS. |
| `docker-compose.yml` | Serviços `web`, `db` (MySQL 8.4) e `worker` (cron). |
| `.dockerignore` | Evita colocar segredos, uploads e logs na imagem. |
| `.env.example` | Modelo de variáveis (copiado para `.env`). |

## 1. Configuração

```bash
cp .env.example .env
nano .env    # senhas do MySQL e porta
```

Crie as pastas persistentes e dê permissão ao usuário do Apache
(`www-data`, uid 33):

```bash
mkdir -p keys uploads/thumbs storage/cache storage/logs storage/backups storage/templates
sudo chown -R 33:33 config uploads storage keys
```

- `config/`, `uploads/` e `storage/` são montados como volumes: os dados
  sobrevivem a reconstruir a imagem.
- `keys/` guarda a chave de criptografia do CMS (`encryption.key`). **Inclua-a
  nos seus backups**: sem ela não é possível decifrar os dados criptografados.

## 2. Iniciar

```bash
docker compose up -d --build
docker compose ps          # db deve estar "healthy"
docker compose logs -f web
```

Abra `http://localhost:8080/eolo-setup/` e no instalador use:

> O instalador está protegido (Camada 2): antes de abri-lo crie o arquivo vazio
> `config/install.enable` (`touch config/install.enable`). Ao terminar ele é
> removido automaticamente e `/eolo-setup/` passa a responder 404.

- Host: `db`
- Usuário / senha / banco de dados: os do `.env`
- URL: `http://localhost:8080`

Ao terminar, confirme que `config/config.php` tem
`define('URLROOT', 'http://localhost:8080');` (se mudar, reinicie `web`).

## 3. Healthchecks

O compose define duas verificações automáticas:

| Serviço | Verificação | Frequência |
|---|---|---|
| `db` | `mysqladmin ping` | a cada 10 s |
| `web` | `curl http://localhost/health` | a cada 30 s |

- Não deixam nada lento: são sondas pequenas dentro do contêiner.
- `web` só inicia quando `db` está `healthy` (`depends_on: service_healthy`).
- Para ver o estado:

```bash
docker compose ps
docker inspect --format '{{.State.Health.Status}}' eolo-db-1
docker inspect --format '{{.State.Health.Status}}' eolo-web-1
```

Se um healthcheck falhar repetidamente, `restart: unless-stopped` reinicia o
contêiner. Você pode desativá-los removendo o bloco `healthcheck`.

## 4. Vídeo (ffmpeg opcional)

A transcodificação de vídeo enviado usa `ffmpeg`, que **não** vem instalado por
padrão (adiciona ~250 MB à imagem). Para ativar:

```bash
# opção A: no .env
WITH_FFMPEG=1
docker compose up -d --build

# opção B: pontual
docker compose build --build-arg WITH_FFMPEG=1
```

Verificar:

```bash
docker compose exec web ffmpeg -version
docker compose exec web php bin/transcode_worker.php   # mostra o uso sem argumentos
tail -f storage/logs/transcode.log
```

Sem ffmpeg as imagens continuam funcionando (GD), mas os vídeos ficam com
`processing_status = failed`. Ative apenas se enviar vídeos.

## 5. HTTPS com proxy reverso (recomendado, não incluído)

O compose publica a porta `8080` em HTTP. Em produção coloque um proxy com TLS
na frente (Caddy é o mais simples):

```caddyfile
exemplo.com {
    reverse_proxy 127.0.0.1:8080
}
```

Mudanças recomendadas então:

1. No `docker-compose.yml`, publique apenas em loopback:
   `ports: ["127.0.0.1:8080:80"]`.
2. No `config/config.php`, `URLROOT` = `https://exemplo.com`.
3. Abra as portas 80/443 do proxy, não a 8080.

## 6. Backups e atualização

```bash
# banco de dados
docker compose exec db mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" eolo > backup.sql

# arquivos + chave (a partir do host)
tar czf eolo-files-$(date +%F).tgz config uploads storage keys
```

Atualizar para um release novo:

```bash
# substitua o código pelo do ZIP novo mantendo os volumes
docker compose up -d --build
# execute as migrações pendentes se o release as trouxer
docker compose exec web php database/migrate_media_variants.php
```

## 7. Problemas comuns

| Sintoma | Causa / solução |
|---|---|
| O login não entra e o log diz "No se pudo proteger el directorio privado de cifrado" | `EOLO_ENCRYPTION_KEY_DIR` não está fora do docroot ou `keys/` não é gravável pelo uid 33. |
| Erros de permissão ao enviar mídia | `sudo chown -R 33:33 uploads storage config` |
| Redirecionamentos estranhos após o login | `URLROOT` em `config.php` não coincide com a URL real. |
| "Access denied" ao conectar no banco | Senha do `.env` ≠ `DB_PASS` de `config.php`. |
| O ZIP é enviado mas nada mais funciona | `vendor/` não está na imagem: reconstrua com `docker compose build --no-cache`. |

Logs úteis:

```bash
docker compose logs -f web
tail -f storage/logs/app.log
```
