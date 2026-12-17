<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/tests/Support/TestDatabase.php';

$host = getenv('DB_HOST') ?: '127.0.0.1';
$name = getenv('DB_NAME') ?: '';
$port = getenv('DB_PORT') ?: '8889';
$user = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASS') === false ? 'root' : (string) getenv('DB_PASS');

if (!App\Tests\Support\TestDatabase::validTarget($host, $name)
    || filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) === false) {
    fwrite(STDERR, "Uso local de ensayo: DB_NAME=eolo_web_test_<sufijo> php database/migrate_page_compositions.php\n");
    exit(2);
}

try {
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 3,
    ]);
    App\Services\PageCompositionSchema::migrate($pdo);
    fwrite(STDOUT, "Esquema de composición verificado en {$name}. No se transformaron secciones existentes.\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'Migración de ensayo fallida (' . $error->getCode() . '). Usa un backup y revisa el esquema antes de repetir.\n');
    exit(1);
}
