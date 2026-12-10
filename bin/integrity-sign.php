<?php
declare(strict_types=1);

/**
 * Eolo Web — signed integrity manifest tool (Ed25519 / libsodium).
 *
 * Mirrors bin/update-sign.php / bin/license-sign.php but for the
 * "núcleo protegido" manifest verified by IntegrityService::verifySignedManifest()
 * (plan de arquitectura de seguridad y licenciamiento, sección 6).
 *
 * Why this exists separately from the local baseline (/admin/security "Set
 * Baseline" button): that baseline is generated AND trusted by the client's
 * own server — an attacker with write access can tamper a core file and
 * simply re-click "Set Baseline" to make the tampering invisible to
 * runScan(). A manifest signed with a key that never touches the client's
 * server closes that hole: the CMS can detect "this file doesn't match what
 * Eolo Hosting shipped", independently of whatever the local baseline says.
 *
 * The CMS only ever holds the PUBLIC key (config: CMS_INTEGRITY_PUBLIC_KEY).
 * The SECRET key must never ship inside the distributed CMS package — it
 * belongs to Eolo Hosting's release/build pipeline (Fase E), run OFFLINE,
 * same custody rules as the update- and license-signing keys (ver sección 7
 * del plan — usar un par de claves DISTINTO por cada uno de los tres usos).
 *
 *   Generate a keypair:
 *     php bin/integrity-sign.php keygen
 *
 *   Build + sign a manifest for the protected core (app/Core, Controllers,
 *   Models, Services, index.php, eolo-setup/*.php, database/*.php, scripts/*.php
 *   — the same file set Fase A stamped with copyright headers):
 *     php bin/integrity-sign.php build-manifest <version> <SECRET_KEY_B64|@archivo> [outfile]
 *       → writes storage/security/release-manifest.json by default.
 *
 *   Verify a manifest's signature locally (sanity check):
 *     php bin/integrity-sign.php verify-manifest <manifest.json> <PUBLIC_KEY_B64>
 */

if (!extension_loaded('sodium')) {
    fwrite(STDERR, "ext-sodium no está disponible.\n");
    exit(2);
}

$argv0 = 'php bin/integrity-sign.php';
$cmd   = $argv[1] ?? '';
$root  = dirname(__DIR__);

$readArg = static function (?string $v): ?string {
    if ($v === null) return null;
    if (str_starts_with($v, '@')) {
        $data = @file_get_contents(substr($v, 1));
        return $data === false ? null : trim($data);
    }
    return trim($v);
};

/** Same canonicalization convention as bin/license-sign.php. */
$canonicalize = static function (array $data): string {
    ksort($data);
    return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
};

/** The exact file set this tool covers — must match Fase A's core scope. */
$coreFileList = static function (string $root): array {
    $files = [];
    foreach (['app/Core', 'app/Controllers', 'app/Models', 'app/Services'] as $dir) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $file) {
            /** @var SplFileInfo $file */
            if ($file->isDir() || $file->getExtension() !== 'php') continue;
            $rel = str_replace($root . '/', '', $file->getRealPath());
            $files[] = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
        }
    }
    foreach (['index.php', 'eolo-setup/index.php', 'eolo-setup/checks.php'] as $f) {
        if (is_file($root . '/' . $f)) $files[] = $f;
    }
    foreach (['database', 'scripts'] as $dir) {
        foreach (glob($root . '/' . $dir . '/*.php') ?: [] as $abs) {
            $files[] = $dir . '/' . basename($abs);
        }
    }
    sort($files);
    return $files;
};

switch ($cmd) {
    case 'keygen': {
        $pair   = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        echo "PUBLIC_KEY (config CMS_INTEGRITY_PUBLIC_KEY):\n";
        echo base64_encode($public) . "\n\n";
        echo "SECRET_KEY (guárdala offline, NUNCA en el servidor del cliente):\n";
        echo base64_encode($secret) . "\n";
        exit(0);
    }

    case 'build-manifest': {
        $version = $argv[2] ?? '';
        $secB64  = $readArg($argv[3] ?? null);
        $outfile = $argv[4] ?? ($root . '/storage/security/release-manifest.json');
        if ($version === '' || $secB64 === null) {
            fwrite(STDERR, "Uso: $argv0 build-manifest <version> <SECRET_KEY_B64|@archivo> [outfile]\n");
            exit(2);
        }
        $secret = base64_decode($secB64, true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            fwrite(STDERR, "SECRET_KEY inválida.\n");
            exit(2);
        }

        $files = [];
        foreach ($coreFileList($root) as $rel) {
            $hash = hash_file('sha256', $root . '/' . $rel);
            if ($hash !== false) $files[$rel] = $hash;
        }

        $unsigned = ['version' => $version, 'files' => $files];
        $canon = $canonicalize($unsigned);
        $sig   = sodium_crypto_sign_detached($canon, $secret);

        $signed = $unsigned;
        $signed['signature'] = base64_encode($sig);
        ksort($signed);

        if (!is_dir(dirname($outfile))) mkdir(dirname($outfile), 0755, true);
        file_put_contents($outfile, json_encode($signed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        echo "Manifest firmado: $outfile\n";
        echo "Archivos incluidos: " . count($files) . "\n";
        exit(0);
    }

    case 'verify-manifest': {
        $manifestFile = $argv[2] ?? '';
        $pubB64       = $readArg($argv[3] ?? null);
        if ($manifestFile === '' || !is_file($manifestFile) || $pubB64 === null) {
            fwrite(STDERR, "Uso: $argv0 verify-manifest <manifest.json> <PUBLIC_KEY_B64>\n");
            exit(2);
        }
        $data = json_decode((string) file_get_contents($manifestFile), true);
        if (!is_array($data) || !isset($data['version'], $data['files'], $data['signature'])) {
            fwrite(STDERR, "Manifest inválido.\n");
            exit(2);
        }
        $sig = base64_decode((string) $data['signature'], true);
        $pub = base64_decode($pubB64, true);
        if ($sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
            || $pub === false || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            fwrite(STDERR, "Firma o clave pública con formato inválido.\n");
            exit(2);
        }
        $canon = $canonicalize(['version' => $data['version'], 'files' => $data['files']]);
        $ok = sodium_crypto_sign_verify_detached($sig, $canon, $pub);
        echo $ok ? "OK: firma válida\n" : "FALLO: firma inválida\n";
        exit($ok ? 0 : 1);
    }

    default:
        fwrite(STDERR, "Comandos: keygen | build-manifest <version> <secret> [outfile] | verify-manifest <manifest.json> <pub>\n");
        exit(2);
}
