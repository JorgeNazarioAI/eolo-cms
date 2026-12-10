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
 * Migration: enable at-rest encryption for sensitive fields.
 *
 *   1. Widens users.totp_secret to fit ciphertext.
 *   2. Re-encrypts already-stored plaintext values:
 *        - users.totp_secret
 *        - settings.smtp.pass
 *        - settings.maintenance.bypass_pass
 *
 * Idempotent — safe to re-run. Values that already look encrypted (v1:…) are
 * left alone.
 *
 *   php database/migrate_encryption.php
 *   or visit /database/migrate_encryption.php as SUPER_ADMIN.
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';
require_once dirname(__DIR__) . '/app/Core/Crypto.php';

use App\Core\Crypto;

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403);
        die("403 — Esta migración solo puede ejecutarla un SUPER_ADMIN o por CLI.");
    }
}

function out($msg, $ok = true) {
    global $isCli;
    if ($isCli) {
        echo ($ok ? '✓ ' : '✗ ') . $msg . PHP_EOL;
    } else {
        $color = $ok ? '#16a34a' : '#dc2626';
        echo "<li style='color:$color;'>" . htmlspecialchars($msg) . "</li>";
    }
}

if (!$isCli) echo "<h2>Migración: cifrado at-rest</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // 0. Force key bootstrap so we know it works before touching data
    $probeEnc = Crypto::encrypt('probe');
    $probeDec = Crypto::decrypt($probeEnc);
    if ($probeDec !== 'probe') {
        throw new RuntimeException('La clave de cifrado no funciona — abortando migración.');
    }
    out('Clave de cifrado verificada.');

    // 1. Widen users.totp_secret to fit ciphertext, if the 2FA migration was run.
    //    Format: v1:base64(24 nonce + 16 mac + ct) → ~91 chars for a 32-byte secret.
    $stmt = $pdo->prepare(
        "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'totp_secret'"
    );
    $stmt->execute([':db' => DB_NAME]);
    $maxLen = $stmt->fetchColumn();
    $hasTotp = ($maxLen !== false);
    if (!$hasTotp) {
        out("Columna users.totp_secret no existe — corre database/migrate_2fa.php primero si quieres 2FA. Saltando pasos relacionados.", true);
    } else {
        $maxLen = (int) $maxLen;
        if ($maxLen < 255) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN totp_secret VARCHAR(255) DEFAULT NULL");
            out("Columna users.totp_secret ampliada de $maxLen a 255 chars.");
        } else {
            out("Columna users.totp_secret ya tiene capacidad suficiente ($maxLen).");
        }

        // 2. Re-encrypt users.totp_secret values that are still plaintext
        $stmt = $pdo->query("SELECT id, totp_secret FROM users WHERE totp_secret IS NOT NULL AND totp_secret <> ''");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $usersUpgraded = 0;
        foreach ($rows as $r) {
            if (Crypto::looksEncrypted($r['totp_secret'])) continue;
            $enc = Crypto::encrypt($r['totp_secret']);
            $u = $pdo->prepare("UPDATE users SET totp_secret = :s WHERE id = :id");
            $u->execute([':s' => $enc, ':id' => $r['id']]);
            $usersUpgraded++;
        }
        out("Usuarios con totp_secret re-encriptado: $usersUpgraded.");
    }

    // 3. Re-encrypt smtp.pass and maintenance.bypass_pass inside settings.value
    $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :k");
    $upd  = $pdo->prepare("UPDATE settings SET `value` = :v WHERE `key` = :k");

    foreach (['smtp' => 'pass', 'maintenance' => 'bypass_pass'] as $key => $field) {
        $stmt->execute([':k' => $key]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            out("Settings/$key no existe — sin cambios.");
            continue;
        }
        $decoded = json_decode($value, true);
        if (!is_array($decoded) || !isset($decoded[$field]) || $decoded[$field] === '') {
            out("Settings/$key: campo $field vacío — sin cambios.");
            continue;
        }
        if (Crypto::looksEncrypted($decoded[$field])) {
            out("Settings/$key: $field ya estaba cifrado — sin cambios.");
            continue;
        }
        $decoded[$field] = Crypto::encrypt($decoded[$field]);
        $upd->execute([':v' => json_encode($decoded), ':k' => $key]);
        out("Settings/$key: $field cifrado correctamente.");
    }

    out("Migración completada.");
    out("⚠ Haz backup de storage/keys/encryption.key — si se pierde, los datos cifrados no se podrán recuperar.", true);
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) {
        echo "</ul>";
        exit(1);
    }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
