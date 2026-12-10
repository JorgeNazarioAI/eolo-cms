<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @credits    Desarrollado por eolohosting.com y jorgenazario.ai
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
/**
 * System Requirements Checks for the Wizard.
 *
 * Returns a structured list so the UI can show, per requirement:
 *   - a translation key for the label and description (resolved via __t()
 *     in lang.php, so the copy follows $_SESSION['default_lang'])
 *   - the pass/fail state
 *   - whether it is a hard blocker (required) or just recommended
 */

// The release packager embeds the public verification key here.
// Empty in the source checkout: scripts/package.php injects the real key into
// the distributed ZIP. A local/dev installation skips the signature check.
const EOLO_PACKAGE_PUBLIC_KEY = '';

function checkPackageIntegrity(string $root): bool
{
    if (!extension_loaded('sodium')) return false;
    $manifest = $root . '/storage/security/release-manifest.json';
    if (!is_file($manifest)) return false;
    $data = json_decode((string) file_get_contents($manifest), true);
    $files = $data['files'] ?? null;
    $public = base64_decode(EOLO_PACKAGE_PUBLIC_KEY, true);
    $signature = base64_decode((string) ($data['signature'] ?? ''), true);
    if (($data['version'] ?? null) !== EOLO_INSTALLER_VERSION
        || !is_array($files) || !isset($files['index.php'], $files['eolo-setup/installer.sql'], $files['eolo-setup/builder-schema.sql'])
        || $public === false || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
        return false;
    }

    $payload = json_encode(['files' => $files, 'version' => $data['version']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($payload === false || !sodium_crypto_sign_verify_detached($signature, $payload, $public)) return false;

    foreach ($files as $path => $hash) {
        if (!is_string($path) || !preg_match('~^[^/]+(?:/[^/]+)*$~D', $path) || str_contains($path, '\\')
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path) || !is_string($hash)) {
            return false;
        }
        $file = $root . '/' . $path;
        if (!is_file($file) || is_link($file) || !hash_equals($hash, (string) hash_file('sha256', $file))) return false;
    }
    return true;
}

function checkRequirements()
{
    $root = dirname(__DIR__);

    $requirements = [
        [
            'label_key' => 'req_php_label',
            'desc_key'  => 'req_php_desc',
            'desc_args' => [PHP_VERSION],
            'ok'        => version_compare(PHP_VERSION, '8.3.0', '>='),
            'required'  => true,
        ],
        [
            'label_key' => 'req_pdo_label',
            'desc_key'  => 'req_pdo_desc',
            'ok'        => extension_loaded('pdo_mysql'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_mbstring_label',
            'desc_key'  => 'req_mbstring_desc',
            'ok'        => extension_loaded('mbstring'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_openssl_label',
            'desc_key'  => 'req_openssl_desc',
            'ok'        => extension_loaded('openssl'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_json_label',
            'desc_key'  => 'req_json_desc',
            'ok'        => extension_loaded('json'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_gd_label',
            'desc_key'  => 'req_gd_desc',
            'ok'        => extension_loaded('gd'),
            'required'  => false,
        ],
        [
            'label_key' => 'req_zip_label',
            'desc_key'  => 'req_zip_desc',
            'ok'        => extension_loaded('zip'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_core_extensions_label',
            'desc_key'  => 'req_core_extensions_desc',
            'ok'        => extension_loaded('fileinfo') && extension_loaded('sodium'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_config_label',
            'desc_key'  => 'req_config_desc',
            'ok'        => is_writable($root . '/config') && is_writable(__DIR__),
            'required'  => true,
        ],
        [
            'label_key' => 'req_storage_label',
            'desc_key'  => 'req_storage_desc',
            'ok'        => is_writable($root . '/storage'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_uploads_label',
            'desc_key'  => 'req_uploads_desc',
            'ok'        => is_writable($root . '/uploads'),
            'required'  => true,
        ],
        [
            'label_key' => 'req_langs_label',
            'desc_key'  => 'req_langs_desc',
            'ok'        => is_writable($root . '/app/Languages'),
            'required'  => false,
        ],
        [
            'label_key' => 'req_sessions_label',
            'desc_key'  => 'req_sessions_desc',
            'ok'        => session_status() === PHP_SESSION_ACTIVE,
            'required'  => true,
        ],
    ];

    if (EOLO_PACKAGE_PUBLIC_KEY !== '') {
        $requirements[] = [
            'label_key' => 'req_package_signature_label',
            'desc_key'  => 'req_package_signature_desc',
            'ok'        => checkPackageIntegrity($root),
            'required'  => true,
        ];
    }

    // The marker is included only when the package contains encoded PHP.
    if (file_exists($root . '/storage/security/ioncube-build.flag')) {
        $requirements[] = [
            'label_key' => 'req_ioncube_label',
            'desc_key'  => 'req_ioncube_desc',
            'ok'        => function_exists('ioncube_loader_iversion'),
            'required'  => true,
        ];
    }

    // Only *required* checks can block the installer; recommended ones warn.
    $pass = true;
    foreach ($requirements as $req) {
        if ($req['required'] && !$req['ok']) {
            $pass = false;
            break;
        }
    }

    return [$pass, $requirements];
}
