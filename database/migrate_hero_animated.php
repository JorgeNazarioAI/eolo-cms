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
 * Migration: expand sections.type & reusable_sections.type enums to include 'hero_animated'.
 * Seed: Register the generated Nissan 350Z media library assets.
 *
 * Idempotent — safe to re-run.
 *
 *   php database/migrate_hero_animated.php
 *   or visit /database/migrate_hero_animated.php in the browser as SUPER_ADMIN.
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

function out($msg, $ok = true) {
    global $isCli;
    if ($isCli) {
        echo ($ok ? '✓ ' : '✗ ') . $msg . PHP_EOL;
    } else {
        $color = $ok ? '#16a34a' : '#dc2626';
        echo "<li style='color:$color;'>" . htmlspecialchars($msg) . "</li>";
    }
}

if (!$isCli) echo "<h2>Migración: añadir 'hero_animated' a sections y reusable_sections</h2><ul>";

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // 1. Extend sections.type enum
    $stmt = $pdo->query("SHOW COLUMNS FROM sections WHERE Field = 'type'");
    $row  = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        out("Columna `sections.type` no encontrada.", false);
    } else {
        $typeDef = (string) $row['Type'];
        if (strpos($typeDef, "'hero_animated'") !== false) {
            out("`hero_animated` ya está en el enum de `sections.type` — se omite.");
        } else {
            if (preg_match("/^enum\((.+)\)$/i", $typeDef, $m)) {
                $currentValues = $m[1];
                $newDef        = "ENUM($currentValues, 'hero_animated')";
                $pdo->exec("ALTER TABLE sections MODIFY COLUMN type $newDef NOT NULL");
                out("Enum `sections.type` extendido con 'hero_animated'.");
            }
        }
    }

    // 2. Extend reusable_sections.type enum
    $stmt = $pdo->query("SHOW TABLES LIKE 'reusable_sections'");
    $hasReusable = $stmt->fetch();
    if ($hasReusable) {
        $stmt2 = $pdo->query("SHOW COLUMNS FROM reusable_sections WHERE Field = 'type'");
        $row2  = $stmt2->fetch(PDO::FETCH_ASSOC);
        if ($row2) {
            $typeDef2 = (string) $row2['Type'];
            if (strpos($typeDef2, "'hero_animated'") !== false) {
                out("`hero_animated` ya está en el enum de `reusable_sections.type` — se omite.");
            } else {
                if (preg_match("/^enum\((.+)\)$/i", $typeDef2, $m2)) {
                    $currentValues2 = $m2[1];
                    $newDef2        = "ENUM($currentValues2, 'hero_animated')";
                    $pdo->exec("ALTER TABLE reusable_sections MODIFY COLUMN type $newDef2 NOT NULL");
                    out("Enum `reusable_sections.type` extendido con 'hero_animated'.");
                }
            }
        }
    }

    // 3. Register Nissan 350Z images in media library
    $images = [
        [
            'file'  => 'nissan_350z_hero.png',
            'title' => 'Nissan 350Z Hero Cover',
            'alt'   => 'Nissan 350Z plateado en estudio con luces de neón'
        ],
        [
            'file'  => 'nissan_350z_engine.png',
            'title' => 'Nissan 350Z VQ35 Engine',
            'alt'   => 'Detalle del compartimiento del motor VQ35 Biturbo de Nissan 350Z'
        ],
        [
            'file'  => 'nissan_350z_wheels.png',
            'title' => 'Nissan 350Z Brembo Wheels',
            'alt'   => 'Llantas de aleación personalizadas y frenos Brembo de Nissan 350Z'
        ],
        [
            'file'  => 'nissan_350z_drift.png',
            'title' => 'Nissan 350Z Drift Action',
            'alt'   => 'Nissan 350Z derrapando en circuito mojado al atardecer'
        ],
        [
            'file'  => 'nissan_350z_headlight.png',
            'title' => 'Nissan 350Z Headlight CloseUp',
            'alt'   => 'Faro delantero de Nissan 350Z con detalles de fibra de carbono'
        ],
        [
            'file'  => 'nissan_350z_rear.png',
            'title' => 'Nissan 350Z Rear Exhaust',
            'alt'   => 'Vista trasera de Nissan 350Z de noche con escapes de titanio'
        ],
        [
            'file'  => 'nissan_350z_showroom.png',
            'title' => 'Nissan 350Z Showroom',
            'alt'   => 'Nissan 350Z blanco estacionado en showroom minimalista de concreto'
        ],
        [
            'file'  => 'nissan_350z_interior.png',
            'title' => 'Nissan 350Z Interior cabin',
            'alt'   => 'Cabina interior del Nissan 350Z con volante deportivo y asientos Recaro'
        ]
    ];

    foreach ($images as $img) {
        $fullPath = APPROOT . '/uploads/' . $img['file'];
        $url = '/uploads/' . $img['file'];

        // Check if already registered
        $chk = $pdo->prepare("SELECT id FROM media WHERE url = :url");
        $chk->execute([':url' => $url]);
        if ($chk->fetch()) {
            out("Imagen `{$img['file']}` ya está registrada en la biblioteca multimedia.");
            continue;
        }

        $size = file_exists($fullPath) ? filesize($fullPath) : 120000;
        $stmtIns = $pdo->prepare("INSERT INTO media (file_path, url, alt, title, mime, kind, size) VALUES (:fp, :url, :alt, :title, 'image/png', 'image', :size)");
        $stmtIns->execute([
            ':fp'    => 'uploads/' . $img['file'],
            ':url'   => $url,
            ':alt'   => $img['alt'],
            ':title' => $img['title'],
            ':size'  => $size
        ]);
        out("Imagen `{$img['file']}` registrada correctamente con ID: " . $pdo->lastInsertId());
    }

    out("Migración completada correctamente.");
} catch (Throwable $e) {
    out("Error: " . $e->getMessage(), false);
    if (!$isCli) { echo "</ul>"; exit(1); }
    exit(1);
}

if (!$isCli) echo "</ul><p><a href='" . htmlspecialchars(URLROOT) . "/admin'>Volver al panel</a></p>";
