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
 * Migration: widen blog_comments.ip from VARCHAR(45) to VARCHAR(64).
 *
 * Standalone version of the same ALTER that lives in phase2 — useful
 * when phase2 already ran on the install BEFORE we noticed the truncation
 * bug. Safe to run multiple times; only ALTERs when the column is < 64.
 *
 * Background: BlogCommentModel::ipHash() stores SHA-256 hex (64 chars) for
 * GDPR compliance. The original column was sized for raw IPv6 (45 chars),
 * so every comment INSERT failed with SQLSTATE 22001 "Data too long".
 *
 *   php database/migrate_blog_comments_ip_size.php
 *
 * Rollback (only safe with no stored data > 45 chars):
 *   ALTER TABLE blog_comments MODIFY COLUMN ip VARCHAR(45) NULL;
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403); die("403 — Solo SUPER_ADMIN.");
    }
}

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo "<h2>Migración: blog_comments.ip VARCHAR(64)</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $col = $pdo->query("SHOW COLUMNS FROM blog_comments WHERE Field = 'ip'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        out("Columna `blog_comments.ip` no encontrada — corre primero migrate_blog_phase1.php", false);
        if (!$isCli) echo "</ul>";
        exit(1);
    }

    if (preg_match('/varchar\((\d+)\)/i', (string) $col['Type'], $m) && (int) $m[1] < 64) {
        $pdo->exec("ALTER TABLE blog_comments MODIFY COLUMN ip VARCHAR(64) NULL");
        out("blog_comments.ip ampliada de VARCHAR({$m[1]}) → VARCHAR(64).");
    } else {
        out("blog_comments.ip ya está dimensionada correctamente.");
    }

    out("Migración completada.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) echo "</ul>";
    exit(1);
}

if (!$isCli) echo "</ul>";
