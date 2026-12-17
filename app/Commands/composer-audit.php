<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$lockRoot = is_file($root . '/app/Release/composer.lock') ? $root . '/app/Release' : $root;
$phar = $root . '/composer.phar';
$command = is_readable($phar) ? [PHP_BINARY, $phar] : ['composer'];
$command = [...$command, 'audit', '--locked', '--format=json', '--no-interaction', '--no-plugins'];
$status = 'error';
$summary = 'Composer no pudo completar la auditoría.';
$advisories = [];
$abandoned = [];
$lockHash = @hash_file('sha256', $lockRoot . '/composer.lock');
$exitCode = 4;

if ($lockHash !== false && function_exists('proc_open')) {
    $stdout = tmpfile();
    if ($stdout !== false) {
        $process = @proc_open($command, [0 => STDIN, 1 => $stdout, 2 => STDERR], $pipes, $lockRoot);
        if (is_resource($process)) {
            $exitCode = proc_close($process);
            rewind($stdout);
            $report = json_decode((string) stream_get_contents($stdout, 1024 * 1024), true);
            if (in_array($exitCode, [0, 1, 2, 3], true)
                && is_array($report['advisories'] ?? null)
                && hash_file('sha256', $lockRoot . '/composer.lock') === $lockHash) {
                foreach ($report['advisories'] as $package => $items) {
                    foreach ($items as $item) {
                        $link = (string) ($item['link'] ?? '');
                        $advisories[] = [
                            'package' => $package,
                            'title' => (string) ($item['title'] ?? ''),
                            'cve' => (string) ($item['cve'] ?? $item['advisoryId'] ?? ''),
                            'link' => parse_url($link, PHP_URL_SCHEME) === 'https' ? $link : '',
                        ];
                    }
                }
                $abandoned = is_array($report['abandoned'] ?? null) ? array_keys($report['abandoned']) : [];
                $status = $advisories ? 'vulnerable' : ($abandoned ? 'abandoned' : 'clean');
                $summary = match ($status) {
                    'vulnerable' => count($advisories) . ' avisos de seguridad detectados.',
                    'abandoned' => count($abandoned) . ' dependencias abandonadas.',
                    default => 'Sin avisos de seguridad en las dependencias.',
                };
            }
        }
        fclose($stdout);
    }
}

$cache = $root . '/storage/cache';
if (!is_dir($cache) && !@mkdir($cache, 0775, true) && !is_dir($cache)) {
    fwrite(STDERR, "No se pudo preparar el directorio de caché.\n");
    exit(4);
}
$payload = json_encode([
    'status' => $status,
    'summary' => $summary,
    'advisories' => $advisories,
    'abandoned' => $abandoned,
    'ran_at' => gmdate('c'),
    'lock_sha256' => $lockHash,
], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
$temp = tempnam($cache, '.composer-audit-');
if ($temp === false || file_put_contents($temp, $payload) !== strlen($payload)
    || !chmod($temp, 0640) || !rename($temp, $cache . '/composer-audit.json')) {
    if ($temp !== false) {
        @unlink($temp);
    }
    fwrite(STDERR, "No se pudo guardar el resultado de la auditoría.\n");
    exit(4);
}
fwrite(STDOUT, $summary . PHP_EOL);
exit($status === 'error' ? 4 : $exitCode);
