# Despliegue seguro en producción

Lista de verificación para poner Eolo CMS en un servidor real. Complementa
`INSTALL-cpanel.md` y `SECURITY.md`; está basada en las recomendaciones de
OWASP (PHP Configuration Cheat Sheet, Top 10:2025).

## 1. PHP y servidor

- Usa una rama de PHP soportada (8.3 o superior) y aplica las actualizaciones de
  seguridad en días, no en meses.
- Reinicia Apache/PHP-FPM después de cada actualización.

`php.ini` de producción (mínimo recomendado):

```ini
expose_php = Off
display_errors = Off
display_startup_errors = Off
log_errors = On
error_log = /var/log/php/error.log
zend.exception_ignore_args = On

allow_url_include = Off

session.use_strict_mode = 1
session.use_only_cookies = 1
session.cookie_httponly = 1
session.cookie_secure = 1
session.cookie_samesite = Lax

max_execution_time = 60
memory_limit = 256M
post_max_size = 110M
upload_max_filesize = 100M
```

Opcional como capa extra (probar antes): `disable_functions` y `open_basedir`.

## 2. HTTPS y cabeceras

- Sirve todo por HTTPS (TLS 1.2+) y redirige HTTP → HTTPS.
- HSTS (`Strict-Transport-Security`) solo cuando HTTPS funcione en todos los
  subdominios.
- `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: strict-origin-when-cross-origin`,
  `Permissions-Policy: camera=(), microphone=(), geolocation=()`.
- El CMS ya emite CSP con nonce; despliega primero en
  `Content-Security-Policy-Report-Only` si cambias reglas.

## 3. Permisos (Linux/cPanel)

- Código: propietario = usuario del hosting, `755` directorios y `644` archivos.
- Solo `storage/` y `uploads/` necesitan escritura por el usuario de PHP.
- `config/` no debe ser escribible una vez instalado.
- Evita `777`.

## 4. Secretos y configuración

- `config/config.php` nunca va al repositorio (ya está en `.gitignore`).
- La clave de cifrado vive fuera del directorio público
  (`storage/keys/encryption.key` o `EOLO_ENCRYPTION_KEY_DIR`). Si se filtra,
  rótala de inmediato.
- Tras el setup: borra o bloquea `eolo-setup/` y `config/install.enable`.
- Usa claves distintas en desarrollo, staging y producción.

## 5. Base de datos

- Usuario dedicado con los mínimos privilegios (`SELECT, INSERT, UPDATE,
  DELETE` sobre la BD del CMS), nunca `root`.
- Contraseña fuerte y `DB_HOST=localhost` cuando la BD sea local.
- Backups automáticos y una restauración de prueba periódica.

## 6. Despliegue de código

```bash
php composer.phar install --no-dev --optimize-autoloader
php scripts/package.php        # genera dist/eolo-cms-<version>.zip
```

- Sube siempre el ZIP empaquetado (excluye secretos y datos locales).
- En el servidor usa `composer install` (no `update`).
- Si compilas ionCube, protege la clave de firma Ed25519 fuera del servidor.

## 7. Dependencias y CI

- `php composer.phar audit` debe salir limpio antes de cada release.
- El workflow `.github/workflows/ci.yml` ya corre lint, audit y tests en la
  rama `code`.
- Revisa avisos nuevos al menos una vez al mes o automatiza con Dependabot.

## 8. Copias de seguridad (regla 3-2-1)

Tres copias, en dos medios distintos, una fuera del servidor. Al menos una
offline/inmutable, cifrada, y **probada** restaurando de vez en cuando.

## 9. Monitorización

- Revisa `storage/logs/app.log` y el log de errores de PHP.
- Vigila logins fallidos, nuevos usuarios admin y cambios de archivos del core
  (pestaña de Seguridad del panel).
- Mantén el baseline de integridad actualizado tras cada despliegue legítimo.
