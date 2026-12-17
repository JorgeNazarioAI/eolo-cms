<?php
declare(strict_types=1);

use App\Services\UpdateService;
use App\Services\UpdateSignatureService;
use App\Core\CmsVersion;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/vendor/autoload.php';

function releaseSecret(string $variable): string
{
    $file = getenv($variable);
    $raw = $file && is_readable($file) ? file_get_contents($file) : false;
    $secret = is_string($raw) ? base64_decode(trim($raw), true) : false;
    if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        throw new RuntimeException('Configura un archivo privado válido en ' . $variable . '.');
    }
    return $secret;
}

$options = getopt('', ['source:', 'output:', 'minimum:']);
$from = $options['source'] ?? null;
$output = $options['output'] ?? null;
$minimum = $options['minimum'] ?? '2.5';
$temp = null;
$exit = 0;
try {
    if (!is_string($from) || !is_string($output) || !str_ends_with($output, '.zip') || !is_string($minimum)
        || !CmsVersion::isValid($minimum) || !is_dir(dirname($output)) || file_exists($output) || file_exists($output . '.sha256') || file_exists($output . '.sig')) {
        throw new RuntimeException('Uso: php scripts/package-update.php --source=paquete-completo.zip --output=actualizacion.zip [--minimum=2.5]');
    }
    $integritySecret = releaseSecret('EOLO_INTEGRITY_SECRET_KEY_FILE');
    $updateSecret = releaseSecret('EOLO_UPDATE_SECRET_KEY_FILE');
    if (hash_equals(sodium_crypto_sign_publickey_from_secretkey($integritySecret), sodium_crypto_sign_publickey_from_secretkey($updateSecret))) {
        throw new RuntimeException('Utiliza claves separadas para integridad y actualizaciones.');
    }
    $source = new ZipArchive();
    if ($source->open($from, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('No se pudo abrir el paquete completo.');
    }
    $manifest = json_decode((string) $source->getFromName('storage/security/release-manifest.json'), true);
    $version = $manifest['version'] ?? '';
    $signedFiles = $manifest['files'] ?? [];
    $manifestSignature = base64_decode((string) ($manifest['signature'] ?? ''), true);
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
    if (!CmsVersion::isValid($version) || CmsVersion::compare($version, $minimum) < 0
        || !is_array($signedFiles) || !$signedFiles || $manifestSignature === false || strlen($manifestSignature) !== SODIUM_CRYPTO_SIGN_BYTES) {
        throw new RuntimeException('El paquete completo requiere un manifiesto válido de la versión de destino.');
    }
    ksort($signedFiles);
    $integrityPublic = sodium_crypto_sign_publickey_from_secretkey($integritySecret);
    if (!sodium_crypto_sign_verify_detached($manifestSignature, json_encode(['files' => $signedFiles, 'version' => $version], $flags), $integrityPublic)) {
        throw new RuntimeException('El manifiesto del paquete completo no corresponde a la clave de integridad.');
    }

    $temp = tempnam(dirname($output), '.eolo-update-');
    $zip = new ZipArchive();
    if ($temp === false || $zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('No se pudo preparar el ZIP de actualización.');
    }
    $protectedHashes = [];
    foreach ($signedFiles as $path => $hash) {
        $compatible = UpdateService::isEntryAllowed($path);
        $dependencyManifest = in_array($path, ['composer.json', 'composer.lock'], true);
        if (!$compatible && !$dependencyManifest) continue;
        $bytes = $source->getFromName($path);
        if ($bytes === false || !hash_equals($hash, hash('sha256', $bytes))) {
            throw new RuntimeException('El archivo firmado no coincide: ' . $path);
        }
        $target = $dependencyManifest ? 'app/Release/' . $path : $path;
        if (!$zip->addFromString($target, $bytes)) {
            throw new RuntimeException('No se pudo preparar ' . $target);
        }
        if ($target === 'app/VERSION' || preg_match('~^(?:app/Core/|app/Controllers/|app/Models/|app/Services/|app/Commands/|app/Release/)~', $target)) {
            $protectedHashes[$target] = $hash;
        }
    }
    ksort($protectedHashes);
    $coreManifest = ['files' => $protectedHashes, 'version' => $version];
    $coreManifest['signature'] = base64_encode(sodium_crypto_sign_detached(json_encode($coreManifest, $flags), $integritySecret));
    sodium_memzero($integritySecret);
    $sql = $source->getFromName('eolo-setup/builder-schema.sql');
    if ($sql === false || !$zip->addFromString('update.sql', $sql)
        || !$zip->addFromString('app/Release/release-manifest.json', json_encode($coreManifest, $flags | JSON_PRETTY_PRINT))
        || !$zip->addFromString('update_manifest.json', json_encode(['min_version' => $minimum, 'target_version' => $version], $flags))
        || !$zip->close()) {
        throw new RuntimeException('No se pudo guardar la actualización.');
    }
    $source->close();
    $digest = hash_file('sha256', $temp);
    if ($digest === false) throw new RuntimeException('No se pudo comprobar el ZIP.');
    $signature = base64_encode(sodium_crypto_sign_detached($digest, $updateSecret));
    $updatePublic = base64_encode(sodium_crypto_sign_publickey_from_secretkey($updateSecret));
    sodium_memzero($updateSecret);
    (new UpdateSignatureService($updatePublic))->assertAuthentic($temp, $digest, $signature);
    if (!chmod($temp, 0644) || !rename($temp, $output)) throw new RuntimeException('No se pudo publicar el ZIP local.');
    $checksumFile = $digest . '  ' . basename($output) . PHP_EOL;
    $signatureFile = $signature . PHP_EOL;
    if (file_put_contents($output . '.sha256', $checksumFile, LOCK_EX) !== strlen($checksumFile)
        || file_put_contents($output . '.sig', $signatureFile, LOCK_EX) !== strlen($signatureFile)) {
        @unlink($output);
        @unlink($output . '.sha256');
        @unlink($output . '.sig');
        throw new RuntimeException('No se pudieron guardar los datos de verificación.');
    }
    fwrite(STDOUT, "Actualización $version verificada y guardada en $output\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    $exit = 1;
} finally {
    if (is_string($temp) && is_file($temp)) @unlink($temp);
}
exit($exit);
