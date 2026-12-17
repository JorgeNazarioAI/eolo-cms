<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';

$settings = (new App\Models\SettingsModel())->get('audit_settings');
$days = filter_var($settings->retention_days ?? 0, FILTER_VALIDATE_INT);
if ($days === 0) {
    exit;
}
if ($days === false || $days < 0 || !(new App\Models\AuditModel())->cleanup($days)) {
    fwrite(STDERR, "No se pudo aplicar la retención del registro de auditoría.\n");
    exit(1);
}
