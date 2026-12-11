<?php
declare(strict_types=1);

// Run daily from the same PHP CLI used by the other CMS cron jobs.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

try {
    $removed = App\Controllers\CspReportController::purgeExpiredReports();
    echo "Reportes CSP eliminados: $removed\n";
} catch (Throwable $error) {
    fwrite(STDERR, "No se pudo purgar el historial CSP. Comprueba el esquema y permisos de MySQL.\n");
    exit(1);
}
