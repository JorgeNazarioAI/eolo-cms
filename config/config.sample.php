<?php
/**
 * Eolo CMS - Sample Configuration
 *
 * Solo se usa si instalas manualmente (sin el asistente de /eolo-setup/). El asistente
 * genera config/config.php automáticamente con estos mismos valores.
 */

// App Constants
define('APPROOT', dirname(dirname(__FILE__)));
define('URLROOT', 'http://localhost');
define('SITENAME', 'Eolo Web CMS');
require_once APPROOT . '/app/Core/CmsVersion.php';
define('CMS_VERSION', \App\Core\CmsVersion::release());
// Runtime contract: PHP 8.3+ (see composer.json and installer checks).

// DB Constants
define('DB_HOST', 'localhost');
define('DB_USER', '');
define('DB_PASS', '');
define('DB_NAME', '');
define('DB_PORT', '3306');
define('DB_CHARSET', 'utf8mb4');

define('APP_DEBUG', false);

// System utility paths — ajusta si los binarios del hosting viven en otra
// ruta. PHP_CLI_PATH lo usa el worker de transcodificación de vídeo en
// segundo plano; debe apuntar al MISMO PHP que ejecuta el sitio web (en
// hosting compartido, `php` a secas puede resolver a una versión distinta).
define('PHP_CLI_PATH', PHP_BINDIR . '/php');
define('FFMPEG_PATH',  '/usr/bin/ffmpeg');
define('FFPROBE_PATH', '/usr/bin/ffprobe');

// Cookie Secure detrás de un proxy TLS que sobrescribe X-Forwarded-Proto.
// Indica las IP exactas del par inmediato visible como REMOTE_ADDR.
// define('CMS_TRUSTED_HTTPS_PROXIES', ['192.0.2.10']);
// HSTS in seconds, emitted on HTTPS. 0 clears the application's policy.
// define('CMS_HSTS_MAX_AGE', 300);

// Clave de cifrado: variable de entorno EOLO_ENCRYPTION_KEY o directorio privado.
// define('EOLO_ENCRYPTION_KEY_DIR', '/home/cuenta/eolo-keys');

// El panel exige el SHA-256 y una firma Ed25519 de la publicación.
// define('CMS_UPDATE_PUBLIC_KEY', 'BASE64_ED25519_PUBLIC_KEY');
// The Apps catalog uses an independent trust key. Never reuse the CMS updater key.
// define('CMS_APP_CATALOG_PUBLIC_KEY', 'BASE64_ED25519_PUBLIC_KEY');
// define('CMS_ALLOW_UPDATE_UPLOAD', true);

// ── Licensing (optional) ────────────────────────────────────────────────────
// Off by default — keep licensing separate from update verification. Leave unset
// in local/dev environments; only configure once a real licensing server
// exists (plan de arquitectura de seguridad y licenciamiento, Fase C/F).
// A separate Ed25519 keypair from the update-signing one — see
// bin/license-sign.php keygen and the key-custody note in the plan.
// define('CMS_LICENSE_PUBLIC_KEY', 'BASE64_ED25519_PUBLIC_KEY');
// define('CMS_LICENSE_API_URL', 'https://licensing.eolohosting.com');
// define('CMS_LICENSE_CHECK_INTERVAL_DAYS', 7);
// define('CMS_LICENSE_GRACE_DAYS', 14);

// ── Signed integrity manifest (optional) ────────────────────────────────────
// Verifies the protected core against a manifest signed by Eolo Hosting,
// independent of the client-writable local baseline. See
// tools/dev-integrity-signing/README.md and bin/integrity-sign.php.
// define('CMS_INTEGRITY_PUBLIC_KEY', 'BASE64_ED25519_PUBLIC_KEY');

// Optional browser origins for a published form slug. No paths or trailing slash.
// define('CMS_HEADLESS_FORM_ORIGINS', ['contacto' => ['https://app.example.test']]);
