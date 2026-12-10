<?php
declare(strict_types=1);

/**
 * One-time local recovery utility for creating an administrative account.
 * CLI-only; never accepts the password as an argument and never logs it.
 */
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';
require_once dirname(__DIR__) . '/config/config.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este comando solo puede ejecutarse desde CLI.\n");
    exit(1);
}

$email = 'sorogastua@gmail.com';
$input = fopen('php://stdin', 'r');

fwrite(STDOUT, "Nombre completo: ");
$name = trim((string) fgets($input));

fwrite(STDOUT, "Nueva contraseña (no se mostrará): ");
$hidden = false;
try {
    if (function_exists('system')) {
        system('stty -echo');
        $hidden = true;
    }
    $password = rtrim((string) fgets($input), "\r\n");
} finally {
    if ($hidden) system('stty echo');
}
fwrite(STDOUT, PHP_EOL);

if ($name === '' || mb_strlen($name) > 100) {
    fwrite(STDERR, "El nombre no es válido.\n");
    exit(1);
}
if ($password === '' || strlen($password) > 4096) {
    fwrite(STDERR, "La contraseña no es válida.\n");
    exit(1);
}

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
    $insert->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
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
