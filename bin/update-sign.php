<?php
declare(strict_types=1);

/**
 * Eolo Web — update package signing tool (Ed25519 / libsodium).
 *
 * The RELEASE side runs this; the CMS only ever holds the public key.
 *
 *   Generate a keypair (do this once, keep the secret key OFFLINE):
 *     php bin/update-sign.php keygen
 *       → prints PUBLIC_KEY (put in config: CMS_UPDATE_PUBLIC_KEY)
 *         and SECRET_KEY (keep private — never on the server)
 *
 *   Sign a package:
 *     php bin/update-sign.php sign update-2.5.0.zip <SECRET_KEY_B64>
 *     php bin/update-sign.php sign update-2.5.0.zip @secret.key   # read key from file
 *       → prints the SHA-256 and the SIGNATURE (base64) to publish
 *         alongside the release. Paste both into /admin/update.
 *
 *   Verify locally (sanity check before publishing):
 *     php bin/update-sign.php verify update-2.5.0.zip <SIGNATURE_B64> <PUBLIC_KEY_B64>
 *
 *   Build a signed EXAMPLE package for a manual /admin/update smoke test:
 *     php bin/update-sign.php make-example /tmp/qa [<SECRET_KEY_B64>|@secret.key]
 *       → writes /tmp/qa/update-example.zip and prints its SHA-256, its
 *         signature (if a secret key is given) and the exact test steps.
 */

if (!extension_loaded('sodium')) {
    fwrite(STDERR, "ext-sodium no está disponible.\n");
    exit(2);
}

$argv0 = 'php bin/update-sign.php';
$cmd   = $argv[1] ?? '';

/** Read a value that may be inline or an @file reference. */
$readArg = static function (?string $v): ?string {
    if ($v === null) return null;
    if (str_starts_with($v, '@')) {
        $path = substr($v, 1);
        $data = @file_get_contents($path);
        return $data === false ? null : trim($data);
    }
    return trim($v);
};

switch ($cmd) {
    case 'keygen': {
        $pair   = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        echo "PUBLIC_KEY (config CMS_UPDATE_PUBLIC_KEY):\n";
        echo base64_encode($public) . "\n\n";
        echo "SECRET_KEY (guárdala offline, NUNCA en el servidor):\n";
        echo base64_encode($secret) . "\n";
        exit(0);
    }

    case 'sign': {
        $zip    = $argv[2] ?? '';
        $secB64 = $readArg($argv[3] ?? null);
        if ($zip === '' || !is_file($zip)) {
            fwrite(STDERR, "Uso: $argv0 sign <archivo.zip> <SECRET_KEY_B64|@archivo>\n");
            exit(2);
        }
        $secret = $secB64 !== null ? base64_decode($secB64, true) : false;
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            fwrite(STDERR, "SECRET_KEY inválida (se esperaban " . SODIUM_CRYPTO_SIGN_SECRETKEYBYTES . " bytes base64).\n");
            exit(2);
        }
        $hash = hash_file('sha256', $zip); // lowercase hex — the signed message
        $sig  = sodium_crypto_sign_detached($hash, $secret);
        echo "SHA-256:   $hash\n";
        echo "SIGNATURE: " . base64_encode($sig) . "\n";
        exit(0);
    }

    case 'verify': {
        $zip    = $argv[2] ?? '';
        $sigB64 = $readArg($argv[3] ?? null);
        $pubB64 = $readArg($argv[4] ?? null);
        if ($zip === '' || !is_file($zip) || $sigB64 === null || $pubB64 === null) {
            fwrite(STDERR, "Uso: $argv0 verify <archivo.zip> <SIGNATURE_B64> <PUBLIC_KEY_B64>\n");
            exit(2);
        }
        $sig = base64_decode($sigB64, true);
        $pub = base64_decode($pubB64, true);
        if ($sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
            || $pub === false || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            fwrite(STDERR, "Firma o clave pública con formato inválido.\n");
            exit(2);
        }
        $hash = hash_file('sha256', $zip);
        $ok   = sodium_crypto_sign_verify_detached($sig, $hash, $pub);
        echo $ok ? "OK: firma válida\n" : "FALLO: firma inválida\n";
        exit($ok ? 0 : 1);
    }

    case 'make-example': {
        if (!extension_loaded('zip')) {
            fwrite(STDERR, "ext-zip no está disponible.\n");
            exit(2);
        }
        $destDir = $argv[2] ?? '';
        if ($destDir === '') {
            fwrite(STDERR, "Uso: $argv0 make-example <dir-destino> [<SECRET_KEY_B64>|@archivo]\n");
            exit(2);
        }
        if (!is_dir($destDir) && !@mkdir($destDir, 0775, true) && !is_dir($destDir)) {
            fwrite(STDERR, "No se pudo crear el directorio destino: $destDir\n");
            exit(2);
        }

        // A small package that exercises every routing/policy branch:
        //   - core PHP  (app/…)        → overwritten in APPROOT
        //   - a non-admin view         → SHA-256 protected (becomes .new-system
        //                                only if the target modified its copy)
        //   - a public asset (css/…)   → routed to PUBLICROOT
        //   - update.sql               → idempotent migration
        //   - update_manifest.json     → config injection + obsolete deletion
        //                                (applied ONLY if the ZIP is signed)
        //   - version.txt              → version bump shown in the panel
        $entries = [
            'app/Core/ExampleUpdatePing.php' =>
                "<?php\nnamespace App\\Core;\n// Shipped by update-example. Safe to delete.\nclass ExampleUpdatePing { public static function version(): string { return '9.9.9-example'; } }\n",
            'app/Views/home/example-note.twig' =>
                "{# update-example: a non-admin view (SHA-256 protected on update) #}\n<p>Ejemplo de actualización aplicada.</p>\n",
            'css/example-update.css' =>
                "/* update-example: public asset routed to PUBLICROOT */\n.eolo-update-example{outline:2px dashed #20c997}\n",
            'update.sql' =>
                "CREATE TABLE IF NOT EXISTS `eolo_update_example` (\n  `id` INT NOT NULL PRIMARY KEY,\n  `note` VARCHAR(64) NULL\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n",
            'update_manifest.json' => json_encode([
                'target_version'   => '9.9.9-example',
                'config_constants' => ['EXAMPLE_FEATURE_FLAG' => true],
                // Points at a file that almost certainly does not exist, so the
                // deletion is a harmless no-op on a real install.
                'obsolete'         => ['app/Core/LegacyExampleRemoved.php'],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'version.txt' => "9.9.9-example\n",
        ];

        $zipPath = rtrim($destDir, '/') . '/update-example.zip';
        @unlink($zipPath);
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            fwrite(STDERR, "No se pudo crear el ZIP: $zipPath\n");
            exit(2);
        }
        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        $hash = hash_file('sha256', $zipPath);

        $secB64 = $readArg($argv[3] ?? null);
        $sigLine = "(sin firmar — pasa un SECRET_KEY para firmar; sin firma, las\n"
                 . "             operaciones de manifest EXAMPLE_FEATURE_FLAG/obsolete se OMITEN)";
        if ($secB64 !== null) {
            $secret = base64_decode($secB64, true);
            if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                fwrite(STDERR, "SECRET_KEY inválida.\n");
                exit(2);
            }
            $sigLine = base64_encode(sodium_crypto_sign_detached($hash, $secret));
        }

        echo "Paquete de ejemplo creado:\n  $zipPath\n\n";
        echo "SHA-256:   $hash\n";
        echo "SIGNATURE: $sigLine\n\n";
        echo "Pasos de QA manual (usa una instalación de staging, NO producción):\n";
        echo "  1. En config/config.php: define('CMS_ALLOW_UPDATE_UPLOAD', true);\n";
        echo "     y (para probar la ruta firmada) define('CMS_UPDATE_PUBLIC_KEY', '<tu pública>');\n";
        echo "  2. En /admin/security → genera/actualiza el baseline de integridad.\n";
        echo "  3. En /admin/update → sube update-example.zip, pega el SHA-256 y la firma.\n";
        echo "  4. Revisa el reporte: archivos actualizados, migración, versión 9.9.9-example,\n";
        echo "     y (si va firmado) EXAMPLE_FEATURE_FLAG inyectado en config.php.\n";
        echo "  5. Para ver la protección .new-system: antes de subir, modifica un archivo\n";
        echo "     ya baselined (p.ej. css/) y comprueba que NO se sobrescribe.\n";
        echo "  6. Rollback: /admin/backups tiene el snapshot rollback_AUTO_ previo.\n";
        echo "  Limpieza: DROP TABLE eolo_update_example; y borra los archivos *example*.\n";
        exit(0);
    }

    default:
        fwrite(STDERR, "Comandos: keygen | sign <zip> <secret> | verify <zip> <sig> <pub> | make-example <dir> [secret]\n");
        exit(2);
}
