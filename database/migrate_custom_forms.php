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
 * Migration: dynamic form builder (custom_forms phase 1).
 *
 *   - custom_forms:               one row per form (recipients, retention, etc.)
 *   - custom_form_fields:         schema of each form's fields (drag-and-drop builder)
 *   - custom_form_submissions:    received responses with GDPR IP hash + status workflow
 *   - sections.type ENUM:         add 'custom_form' so editor can embed forms
 *
 * Idempotent. CLI or web (SUPER_ADMIN).
 */

require_once dirname(__DIR__) . '/config/config.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    session_start();
    if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'SUPER_ADMIN') {
        http_response_code(403); die('403 — Solo SUPER_ADMIN.');
    }
}

function out(string $m, bool $ok = true): void {
    global $isCli;
    if ($isCli) echo ($ok ? '✓ ' : '✗ ') . $m . PHP_EOL;
    else echo "<li style='color:" . ($ok ? '#16a34a' : '#dc2626') . "'>" . htmlspecialchars($m) . "</li>";
}

if (!$isCli) echo '<h2>Migración: custom forms phase 1</h2><ul>';

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // ── custom_forms ──────────────────────────────────────────────────────
    $exists = $pdo->query("SHOW TABLES LIKE 'custom_forms'")->fetchColumn();
    if ($exists) {
        out('Tabla `custom_forms` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE custom_forms (
                id              INT AUTO_INCREMENT PRIMARY KEY,
                title           VARCHAR(150) NOT NULL,
                slug            VARCHAR(80) NOT NULL UNIQUE,
                description     TEXT NULL,
                recipients      TEXT NULL,
                success_message TEXT NULL,
                email_notify    TINYINT(1) NOT NULL DEFAULT 1,
                is_enabled      TINYINT(1) NOT NULL DEFAULT 1,
                retention_days  INT NOT NULL DEFAULT 365,
                created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                deleted_at      TIMESTAMP NULL DEFAULT NULL,
                INDEX ix_forms_slug (slug),
                INDEX ix_forms_enabled (is_enabled, deleted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `custom_forms` creada.');
    }

    // ── custom_form_fields ────────────────────────────────────────────────
    $exists = $pdo->query("SHOW TABLES LIKE 'custom_form_fields'")->fetchColumn();
    if ($exists) {
        out('Tabla `custom_form_fields` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE custom_form_fields (
                id              INT AUTO_INCREMENT PRIMARY KEY,
                form_id         INT NOT NULL,
                field_key       VARCHAR(80) NOT NULL,
                label           VARCHAR(200) NOT NULL,
                field_type      ENUM(
                    'text','email','tel','url','number','date',
                    'textarea','select','checkbox','radio','hidden','consent','static_text'
                ) NOT NULL DEFAULT 'text',
                placeholder     VARCHAR(200) NULL,
                help_text       TEXT NULL,
                is_required     TINYINT(1) NOT NULL DEFAULT 0,
                sort_order      INT NOT NULL DEFAULT 0,
                options_json    JSON NULL,
                validation_json JSON NULL,
                created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_form_field_key (form_id, field_key),
                INDEX ix_field_form (form_id, sort_order),
                CONSTRAINT fk_field_form FOREIGN KEY (form_id) REFERENCES custom_forms(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `custom_form_fields` creada.');
    }

    // ── custom_form_submissions ───────────────────────────────────────────
    $exists = $pdo->query("SHOW TABLES LIKE 'custom_form_submissions'")->fetchColumn();
    if ($exists) {
        out('Tabla `custom_form_submissions` ya existe.');
    } else {
        $pdo->exec(
            "CREATE TABLE custom_form_submissions (
                id              INT AUTO_INCREMENT PRIMARY KEY,
                form_id         INT NOT NULL,
                data_json       JSON NOT NULL,
                ip_hash         CHAR(64) NOT NULL,
                status          ENUM('new','read','replied','spam') NOT NULL DEFAULT 'new',
                email_status    ENUM('skipped','pending','sending','sent','failed') NOT NULL DEFAULT 'skipped',
                email_error     TEXT NULL,
                submission_key  CHAR(48) NULL,
                email_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 0,
                email_last_attempt_at DATETIME NULL,
                email_next_attempt_at DATETIME NULL,
                email_delivered_to JSON NULL,
                spam_reason     VARCHAR(120) NULL,
                created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX ix_sub_form_time (form_id, created_at),
                INDEX ix_sub_status (status),
                UNIQUE KEY uq_submission_key (submission_key),
                CONSTRAINT fk_sub_form FOREIGN KEY (form_id) REFERENCES custom_forms(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        out('Tabla `custom_form_submissions` creada.');
    }

    // ── sections.type ENUM extension ──────────────────────────────────────
    $stmt = $pdo->query("SHOW COLUMNS FROM sections WHERE Field = 'type'");
    $row  = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $typeDef = (string) $row['Type'];
        if (strpos($typeDef, "'custom_form'") !== false) {
            out("`custom_form` ya está en el enum.");
        } elseif (preg_match("/^enum\((.+)\)$/i", $typeDef, $m)) {
            $newDef = "ENUM(" . $m[1] . ", 'custom_form')";
            $pdo->exec("ALTER TABLE sections MODIFY COLUMN type $newDef NOT NULL");
            out("Enum `sections.type` extendido con 'custom_form'.");
        }
    }

    out('Migración completada.');
} catch (Throwable $e) {
    out('Error: ' . $e->getMessage(), false);
    if (!$isCli) echo '</ul>';
    exit(1);
}

if (!$isCli) echo '</ul>';
