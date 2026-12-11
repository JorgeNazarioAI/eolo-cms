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
 * i18n key-parity checker.
 *
 * Verifica que app/Languages/es.json, en.json y pt.json:
 *   1. Sean JSON válido.
 *   2. Tengan EXACTAMENTE el mismo conjunto de claves.
 *   3. No tengan valores vacíos.
 *
 * Uso:  php scripts/i18n-parity.php
 * Salida: código 0 si todo OK, 1 si hay discrepancias.
 */

$dir   = __DIR__ . '/../app/Languages';
$langs = ['es', 'en', 'pt'];
$data  = [];
$fail  = false;

foreach ($langs as $lang) {
    $file = "$dir/$lang.json";
    if (!is_file($file)) {
        fwrite(STDERR, "[ERROR] Falta el archivo: $file\n");
        exit(1);
    }
    $json = json_decode(file_get_contents($file), true);
    if ($json === null && json_last_error() !== JSON_ERROR_NONE) {
        fwrite(STDERR, "[ERROR] JSON inválido en $lang.json: " . json_last_error_msg() . "\n");
        exit(1);
    }
    $data[$lang] = $json;
}

// Conjunto de referencia = unión de todas las claves.
$allKeys = [];
foreach ($data as $json) {
    $allKeys = array_merge($allKeys, array_keys($json));
}
$allKeys = array_unique($allKeys);
sort($allKeys);

echo "Total de claves distintas: " . count($allKeys) . "\n";

// Claves faltantes por idioma.
foreach ($langs as $lang) {
    $missing = array_values(array_diff($allKeys, array_keys($data[$lang])));
    if ($missing) {
        $fail = true;
        echo "\n[FALTAN en $lang.json] (" . count($missing) . "):\n";
        foreach ($missing as $k) {
            echo "  - $k\n";
        }
    }
}

// Valores vacíos por idioma.
foreach ($langs as $lang) {
    $empty = [];
    foreach ($data[$lang] as $k => $v) {
        if (!is_string($v) || trim($v) === '') {
            $empty[] = $k;
        }
    }
    if ($empty) {
        $fail = true;
        echo "\n[VALOR VACÍO en $lang.json] (" . count($empty) . "):\n";
        foreach ($empty as $k) {
            echo "  - $k\n";
        }
    }
}

if ($fail) {
    echo "\n❌ Paridad de claves FALLIDA.\n";
    exit(1);
}

echo "\n✅ Los 3 idiomas están sincronizados (" . count($allKeys) . " claves, sin vacíos).\n";
exit(0);
