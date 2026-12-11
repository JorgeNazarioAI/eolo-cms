<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
/**
 * Migración: añadir columna sort_order a la tabla pages
 * para permitir la reordenación manual.
 *
 * php database/migrate_pages_add_sort_order.php
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403);
        die("403 — Esta migración solo puede ejecutarla un SUPER_ADMIN o por CLI.");
    }
}

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo "<h2>Migración: pages sort order</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $col = $pdo->query("SHOW COLUMNS FROM pages WHERE Field = 'sort_order'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE pages ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER layout");
        out("pages.sort_order: columna añadida.");
    } else {
        out("pages.sort_order: columna ya existe.");
    }

    $idx = $pdo->query("SHOW INDEX FROM pages WHERE Key_name = 'ix_pages_sort_order'");
    if (!$idx || $idx->rowCount() === 0) {
        $pdo->exec("ALTER TABLE pages ADD KEY ix_pages_sort_order (sort_order)");
        out("Índice ix_pages_sort_order añadido.");
    } else {
        out("Índice ix_pages_sort_order: ya existe.");
    }

    out("Migración completada.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
