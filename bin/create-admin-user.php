<?php
declare(strict_types=1);

/**
 * One-time local recovery utility for creating an administrative account.
 * CLI-only; never accepts the password as an argument and never logs it.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['email:'], $firstUnused);
if ($firstUnused !== $argc || !stream_isatty(STDIN) || !function_exists('system')) {
    fwrite(STDERR, "Uso desde una terminal interactiva: php bin/create-admin-user.php [--email=correo@example.test]\n");
    exit(1);
}

$email = $options['email'] ?? null;
if ($email === null) {
    fwrite(STDOUT, "Correo de la cuenta: ");
    $email = trim((string) fgets(STDIN));
}
if (!is_string($email) || strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "El correo no es válido.\n");
    exit(1);
}

fwrite(STDOUT, "Nombre completo: ");
$name = trim((string) fgets(STDIN));
if ($name === '' || mb_strlen($name) > 100) {
    fwrite(STDERR, "El nombre no es válido.\n");
    exit(1);
}

system('stty -echo', $terminalStatus);
if ($terminalStatus !== 0) {
    fwrite(STDERR, "No se pudo ocultar la entrada de contraseña.\n");
    exit(1);
}
try {
    fwrite(STDOUT, "Contraseña definitiva de la cuenta: ");
    $password = rtrim((string) fgets(STDIN), "\r\n");
    fwrite(STDOUT, "\nConfirma la contraseña: ");
    $confirmation = rtrim((string) fgets(STDIN), "\r\n");
} finally {
    system('stty echo');
    fwrite(STDOUT, PHP_EOL);
}

if ($password === '' || strlen($password) > 72 || str_contains($password, "\0") || !hash_equals($password, $confirmation)) {
    fwrite(STDERR, "La contraseña debe coincidir y tener hasta 72 bytes.\n");
    exit(1);
}
unset($confirmation);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';
require_once dirname(__DIR__) . '/config/config.php';

$errors = (new \App\Services\PasswordPolicyService())->validate($password, $email);
if ($errors) {
    fwrite(STDERR, "La contraseña no cumple la política:\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$check->execute([$email]);
if ($check->fetchColumn()) {
    fwrite(STDERR, "La cuenta ya existe; no se modificó ninguna cuenta.\n");
    exit(2);
}

$pdo->beginTransaction();
try {
    $insert = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, \'SUPER_ADMIN\', \'ACTIVE\')'
    );
    $insert->execute([$name, $email, \App\Core\Security::hashPassword($password)]);
    $id = (int) $pdo->lastInsertId();

    $audit = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, entity, entity_id, diff_json) VALUES (NULL, ?, ?, ?, ?)'
    );
    $audit->execute([
        'CLI_CREATE_ADMIN',
        'users',
        $id,
        json_encode(['source' => 'local_cli', 'role' => 'SUPER_ADMIN'], JSON_THROW_ON_ERROR),
    ]);
    $pdo->commit();
    fwrite(STDOUT, "Cuenta administrativa creada correctamente.\n");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "No se pudo crear la cuenta; no se aplicaron cambios.\n");
    exit(1);
}
