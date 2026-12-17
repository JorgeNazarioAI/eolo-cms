<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

try {
    $pdo = App\Core\Database::getInstance()->getPdo();
    $history = $pdo->exec('DELETE FROM editorial_ai_history WHERE expires_at<=NOW()');
    $usage = $pdo->exec('DELETE FROM editorial_ai_usage WHERE created_at<DATE_SUB(NOW(), INTERVAL 12 MONTH)');
    echo 'Historial cifrado eliminado: ' . (int) $history . PHP_EOL;
    echo 'Registros de uso eliminados: ' . (int) $usage . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "No se pudo purgar el historial editorial. Comprueba la migración y la base de ensayo.\n");
    exit(1);
}
