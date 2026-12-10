<?php
/**
 * Optional CLI cron: retries due custom-form notifications.
 * Suggested schedule: every 5 minutes, after migrate_custom_forms.php and
 * migrate_form_delivery_retries.php have been applied.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

$sent = (new \App\Services\FormDeliveryService())->deliverPending(20);
echo "Formularios enviados: {$sent}\n";
