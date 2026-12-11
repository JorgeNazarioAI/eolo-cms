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
 * Migration: deduplicate menu_style ↔ brand_colors.
 *
 * The header/menu used to carry its own copy of color fields that overlap
 * with the global corporate palette (link_color, link_hover_color, cta_*),
 * plus a menu-specific background (bg_color). This migration:
 *
 *   1. Backs up both settings rows to *_backup_<date> keys.
 *   2. Promotes any customised menu color into brand_colors, but ONLY when
 *      the corresponding brand_colors token is still at its default — never
 *      overwrites an already-customised global token.
 *   3. Drops the 6 color fields from menu_style, leaving only behavior
 *      (bg_opacity, transition_speed, cta_enabled, cta_text, cta_url).
 *
 * Mapping (menu_style key → brand_colors token):
 *   bg_color         → menu_bg
 *   link_color       → link
 *   link_hover_color → link_hover
 *   cta_bg_color     → btn_primary_bg
 *   cta_hover_color  → btn_primary_hover_bg
 *   cta_text_color   → btn_primary_text
 *
 * Idempotent — safe to re-run. If menu_style no longer has color fields,
 * the migration is a no-op.
 *
 *   php database/migrate_menu_style_dedup.php
 *   or visit /database/migrate_menu_style_dedup.php as SUPER_ADMIN.
 *
 *   Rollback: visit/run with ?rollback=1 — restores from the backup rows.
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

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

$rollback = !$isCli
    ? isset($_GET['rollback'])
    : in_array('--rollback', $argv ?? [], true);

if (!$isCli) echo "<h2>Migración: dedup menu_style ↔ brand_colors</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $getJson = static function (PDO $pdo, string $key): ?array {
        $stmt = $pdo->prepare("SELECT value FROM settings WHERE `key` = :k");
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $decoded = json_decode($row['value'], true);
        return is_array($decoded) ? $decoded : null;
    };

    $putJson = static function (PDO $pdo, string $key, array $value): void {
        $stmt = $pdo->prepare("REPLACE INTO settings (`key`, `value`) VALUES (:k, :v)");
        $stmt->execute([':k' => $key, ':v' => json_encode($value)]);
    };

    $delKey = static function (PDO $pdo, string $key): void {
        $stmt = $pdo->prepare("DELETE FROM settings WHERE `key` = :k");
        $stmt->execute([':k' => $key]);
    };

    // ── Rollback path ─────────────────────────────────────────────────────
    if ($rollback) {
        $bMenu  = null;
        $bBrand = null;
        // Find the most recent backup pair
        $stmt = $pdo->query("SELECT `key` FROM settings WHERE `key` LIKE 'menu_style_backup_%' ORDER BY `key` DESC LIMIT 1");
        $bMenuKey = ($r = $stmt->fetch(PDO::FETCH_ASSOC)) ? $r['key'] : null;
        $stmt = $pdo->query("SELECT `key` FROM settings WHERE `key` LIKE 'brand_colors_backup_%' ORDER BY `key` DESC LIMIT 1");
        $bBrandKey = ($r = $stmt->fetch(PDO::FETCH_ASSOC)) ? $r['key'] : null;

        if ($bMenuKey)  $bMenu  = $getJson($pdo, $bMenuKey);
        if ($bBrandKey) $bBrand = $getJson($pdo, $bBrandKey);

        if (!$bMenuKey && !$bBrandKey) {
            out("No hay backups que restaurar.", false);
        } else {
            if ($bMenu  !== null) { $putJson($pdo, 'menu_style',   $bMenu);  out("Restaurado menu_style desde $bMenuKey."); }
            if ($bBrand !== null) { $putJson($pdo, 'brand_colors', $bBrand); out("Restaurado brand_colors desde $bBrandKey."); }
            out("Rollback completado. Los backups quedan en la tabla por si quieres borrarlos a mano.");
        }
    } else {
        // ── Forward migration ──────────────────────────────────────────────
        $menu  = $getJson($pdo, 'menu_style')   ?? [];
        $brand = $getJson($pdo, 'brand_colors') ?? [];

        $colorMap = [
            'bg_color'         => 'menu_bg',
            'link_color'       => 'link',
            'link_hover_color' => 'link_hover',
            'cta_bg_color'     => 'btn_primary_bg',
            'cta_hover_color'  => 'btn_primary_hover_bg',
            'cta_text_color'   => 'btn_primary_text',
        ];

        // Defaults from BrandingPresenter — single source of truth.
        $brandDefaults = \App\Core\BrandingPresenter::DEFAULTS;

        $hasMenuColorFields = false;
        foreach ($colorMap as $oldKey => $_) {
            if (array_key_exists($oldKey, $menu)) {
                $hasMenuColorFields = true;
                break;
            }
        }

        if (!$hasMenuColorFields) {
            out("menu_style ya no contiene campos de color — nada que migrar.");
        } else {
            // 1. Backup
            $date = date('Y_m_d_His');
            if (!empty($menu))  $putJson($pdo, "menu_style_backup_$date",   $menu);
            if (!empty($brand)) $putJson($pdo, "brand_colors_backup_$date", $brand);
            out("Backups creados: menu_style_backup_$date, brand_colors_backup_$date.");

            // 2. Promote customised values into brand_colors when safe
            $promoted = 0;
            $skipped  = 0;
            foreach ($colorMap as $oldKey => $brandToken) {
                if (!array_key_exists($oldKey, $menu)) continue;
                $val = $menu[$oldKey];
                if (!is_string($val) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $val)) continue;

                $brandCurrent = $brand[$brandToken] ?? ($brandDefaults[$brandToken] ?? null);
                $brandIsDefault = ($brandCurrent === ($brandDefaults[$brandToken] ?? null));

                if (strtolower($val) === strtolower((string) $brandCurrent)) {
                    // already in sync; nothing to do
                    continue;
                }

                if ($brandIsDefault) {
                    $brand[$brandToken] = strtolower($val);
                    $promoted++;
                    out("Promovido $oldKey ($val) → brand_colors.$brandToken.");
                } else {
                    $skipped++;
                    out("Conflicto $oldKey=$val vs brand_colors.$brandToken=$brandCurrent — conservando el global.", false);
                }
            }

            // 3. Drop the 6 color fields from menu_style
            foreach ($colorMap as $oldKey => $_) {
                unset($menu[$oldKey]);
            }
            $putJson($pdo, 'menu_style',   $menu);
            $putJson($pdo, 'brand_colors', $brand);

            out("menu_style depurado ($promoted color(es) migrado(s), $skipped conflicto(s)).");
            out("Migración completada correctamente.");
        }
    }
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) {
        echo "</ul>";
        exit(1);
    }
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
