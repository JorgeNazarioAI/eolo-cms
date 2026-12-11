<?php
declare(strict_types=1);

/** Individual, audited MFA recovery. There is intentionally no HTTP equivalent. */
if (PHP_SAPI !== 'cli') { fwrite(STDERR, "Este comando solo puede ejecutarse por CLI.\n"); exit(1); }
require_once dirname(__DIR__) . '/config/config.php';

$userId = null; $yes = false;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--user-id=')) $userId = filter_var(substr($arg, 10), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($arg === '--yes') $yes = true;
}
if (!$userId) { fwrite(STDERR, "Uso: php bin/login-security-recover-mfa.php --user-id=ID --yes\n"); exit(2); }
if (!$yes) { fwrite(STDERR, "Esta acción elimina el MFA y códigos del usuario indicado y revoca sus sesiones. Añade --yes para confirmar.\n"); exit(2); }

$pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$check = $pdo->prepare("SELECT id FROM users WHERE id = ? AND status = 'ACTIVE' LIMIT 1"); $check->execute([(int) $userId]);
if (!$check->fetchColumn()) { fwrite(STDERR, "Usuario activo no encontrado.\n"); exit(3); }
$pdo->beginTransaction();
try {
    $pdo->prepare('DELETE FROM user_recovery_codes WHERE user_id = ?')->execute([(int) $userId]);
    $pdo->prepare('DELETE FROM user_mfa WHERE user_id = ?')->execute([(int) $userId]);
    $pdo->prepare("UPDATE user_sessions SET revoked_at = COALESCE(revoked_at,NOW()), revoked_reason = COALESCE(revoked_reason,'mfa_recovery') WHERE user_id = ?")->execute([(int) $userId]);
    $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity, entity_id, diff_json) VALUES (?, 'MFA_RECOVERY_CLI', 'security', ?, ?)")->execute([(int) $userId, (int) $userId, json_encode(['scope' => 'individual', 'source' => 'cli'])]);
    $pdo->prepare("INSERT INTO auth_events (user_id,event,outcome) VALUES (?, 'mfa_recovery_cli', 'success')")->execute([(int) $userId]);
    $pdo->commit();
    echo "Recuperación MFA aplicada al usuario indicado; sesiones revocadas y auditoría registrada.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "No se pudo completar la recuperación.\n"); exit(4);
}
