<?php
declare(strict_types=1);

/**
 * Eolo Web — license signing tool (Ed25519 / libsodium).
 *
 * Mirrors bin/update-sign.php but for license payloads instead of update
 * ZIPs. The real licensing.eolohosting.com server (Fase F del plan) would
 * run "sign-payload" internally on activation; this CLI exists so the local
 * dev stub (tools/dev-license-server/) and manual testing can produce valid
 * signed licenses without that server existing yet.
 *
 * The CMS only ever holds the PUBLIC key (config: CMS_LICENSE_PUBLIC_KEY).
 * The SECRET key must never ship inside the distributed CMS package.
 *
 *   Generate a keypair:
 *     php bin/license-sign.php keygen
 *
 *   Sign a license payload (canonical JSON on stdin or a file):
 *     php bin/license-sign.php sign-payload payload.json <SECRET_KEY_B64>
 *       → prints payload (base64) and signature (base64), ready to write
 *         into config/license.key as {"payload":"...","signature":"..."}
 *
 *   Verify locally:
 *     php bin/license-sign.php verify-payload payload.json <SIGNATURE_B64> <PUBLIC_KEY_B64>
 */

if (!extension_loaded('sodium')) {
    fwrite(STDERR, "ext-sodium no está disponible.\n");
    exit(2);
}

$argv0 = 'php bin/license-sign.php';
$cmd   = $argv[1] ?? '';

/** Read a value that may be inline or an @file reference. */
$readArg = static function (?string $v): ?string {
    if ($v === null) return null;
    if (str_starts_with($v, '@')) {
        $data = @file_get_contents(substr($v, 1));
        return $data === false ? null : trim($data);
    }
    return trim($v);
};

/** Canonicalize a JSON payload: decode + re-encode with sorted keys, so the
 *  signed bytes are deterministic regardless of how the source file was
 *  formatted. */
$canonicalize = static function (string $rawJson): ?string {
    $data = json_decode($rawJson, true);
    if (!is_array($data)) return null;
    ksort($data);
    return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
};

switch ($cmd) {
    case 'keygen': {
        $pair   = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        echo "PUBLIC_KEY (config CMS_LICENSE_PUBLIC_KEY):\n";
        echo base64_encode($public) . "\n\n";
        echo "SECRET_KEY (guárdala offline, NUNCA en el servidor del cliente):\n";
        echo base64_encode($secret) . "\n";
        exit(0);
    }

    case 'sign-payload': {
        $file   = $argv[2] ?? '';
        $secB64 = $readArg($argv[3] ?? null);
        $raw    = $file === '-' ? stream_get_contents(STDIN) : @file_get_contents($file);
        if ($raw === false || $raw === '' || $secB64 === null) {
            fwrite(STDERR, "Uso: $argv0 sign-payload <archivo.json|-> <SECRET_KEY_B64|@archivo>\n");
            exit(2);
        }
        $canon = $canonicalize($raw);
        if ($canon === null) {
            fwrite(STDERR, "JSON de payload inválido.\n");
            exit(2);
        }
        $secret = base64_decode($secB64, true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            fwrite(STDERR, "SECRET_KEY inválida.\n");
            exit(2);
        }
        $sig = sodium_crypto_sign_detached($canon, $secret);
        echo "PAYLOAD (base64):   " . base64_encode($canon) . "\n";
        echo "SIGNATURE (base64): " . base64_encode($sig) . "\n";
        exit(0);
    }

    case 'verify-payload': {
        $file   = $argv[2] ?? '';
        $sigB64 = $readArg($argv[3] ?? null);
        $pubB64 = $readArg($argv[4] ?? null);
        $raw    = $file === '-' ? stream_get_contents(STDIN) : @file_get_contents($file);
        if ($raw === false || $sigB64 === null || $pubB64 === null) {
            fwrite(STDERR, "Uso: $argv0 verify-payload <archivo.json|-> <SIGNATURE_B64> <PUBLIC_KEY_B64>\n");
            exit(2);
        }
        $canon = $canonicalize($raw);
        $sig   = base64_decode($sigB64, true);
        $pub   = base64_decode($pubB64, true);
        if ($canon === null || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
            || $pub === false || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            fwrite(STDERR, "Payload, firma o clave pública con formato inválido.\n");
            exit(2);
        }
        $ok = sodium_crypto_sign_verify_detached($sig, $canon, $pub);
        echo $ok ? "OK: firma válida\n" : "FALLO: firma inválida\n";
        exit($ok ? 0 : 1);
    }

    default:
        fwrite(STDERR, "Comandos: keygen | sign-payload <json> <secret> | verify-payload <json> <sig> <pub>\n");
        exit(2);
}
