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
 * Migration: add `kind` column to `media` so icons can live in the same
 * uploads pipeline as regular images without leaking into the image picker.
 *
 *   kind = 'image' → default; visible in every media picker.
 *   kind = 'icon'  → managed by the icon library; filtered out of the
 *                    image pickers, badged in the general media library.
 *
 * Idempotent. Safe to re-run. CLI or web (SUPER_ADMIN only).
 *
 *   php database/migrate_media_add_kind.php
 *
 * To roll back manually:
 *   ALTER TABLE media DROP INDEX ix_media_kind, DROP COLUMN kind;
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

function out(string $msg, bool $ok = true): void {
    global $isCli;
    if ($isCli) {
        echo ($ok ? '✓ ' : '✗ ') . $msg . PHP_EOL;
    } else {
        $color = $ok ? '#16a34a' : '#dc2626';
        echo "<li style='color:$color;'>" . htmlspecialchars($msg) . "</li>";
    }
}

if (!$isCli) echo "<h2>Migración: añadir media.kind</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Column existence
    $colStmt = $pdo->query("SHOW COLUMNS FROM media LIKE 'kind'");
    $hasCol  = $colStmt && $colStmt->rowCount() > 0;

    if ($hasCol) {
        out("La columna `media.kind` ya existe — nada que hacer.");
    } else {
        $pdo->exec(
            "ALTER TABLE media
              ADD COLUMN kind ENUM('image','icon') NOT NULL DEFAULT 'image' AFTER mime"
        );
        out("Columna `media.kind` añadida (default='image').");
    }

    // Index existence
    $idxStmt = $pdo->query("SHOW INDEX FROM media WHERE Key_name = 'ix_media_kind'");
    $hasIdx  = $idxStmt && $idxStmt->rowCount() > 0;

    if ($hasIdx) {
        out("El índice `ix_media_kind` ya existe — nada que hacer.");
    } else {
        $pdo->exec("ALTER TABLE media ADD KEY ix_media_kind (kind)");
        out("Índice `ix_media_kind` añadido.");
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
