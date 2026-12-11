<?php
/** Adds idempotency and bounded email-delivery state to form submissions. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/config/config.php';
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $columns = $pdo->query('SHOW COLUMNS FROM custom_form_submissions')->fetchAll(PDO::FETCH_COLUMN);
    $definitions = [
        'submission_key' => 'CHAR(48) NULL AFTER ip_hash',
        'email_attempts' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
        'email_last_attempt_at' => 'DATETIME NULL',
        'email_next_attempt_at' => 'DATETIME NULL AFTER email_error',
        'email_delivered_to' => 'JSON NULL',
    ];
    foreach ($definitions as $name => $definition) {
        if (!in_array($name, $columns, true)) {
            $pdo->exec("ALTER TABLE custom_form_submissions ADD COLUMN $name $definition");
        }
    }
    if (!$pdo->query("SHOW INDEX FROM custom_form_submissions WHERE Key_name='uq_submission_key'")->fetchColumn()) {
        $pdo->exec('ALTER TABLE custom_form_submissions ADD UNIQUE KEY uq_submission_key (submission_key)');
    }
    $type = $pdo->query("SHOW COLUMNS FROM custom_form_submissions WHERE Field='email_status'")->fetch(PDO::FETCH_ASSOC);
    if ($type && !str_contains((string) $type['Type'], "'sending'")) {
        $pdo->exec("ALTER TABLE custom_form_submissions MODIFY email_status ENUM('skipped','pending','sending','sent','failed') NOT NULL DEFAULT 'skipped'");
    }
    echo '✓ Migración de formularios completada.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, '✗ Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
