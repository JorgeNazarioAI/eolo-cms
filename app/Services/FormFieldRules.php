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
declare(strict_types=1);

namespace App\Services;

/**
 * Per-field-type validation + sanitization for the dynamic form pipeline.
 *
 * Pure functions, no IO. The FormSubmitController calls validate() once per
 * field with the raw POST value and gets back either a sanitized string or
 * an error message.
 *
 *   - Validation is strict and server-side (HTML5 `required` is advisory).
 *   - Strings are length-capped to keep `data_json` bounded.
 *   - Email/URL/Tel etc. use PHP's filter_var family rather than regex.
 *   - `consent` is a special checkbox that MUST be true (GDPR compliance).
 */
final class FormFieldRules
{
    /** Per-type maximum stored characters. Long-form text gets a fatter cap. */
    private const MAX_LEN = [
        'text'     => 250,
        'email'    => 200,
        'tel'      => 30,
        'url'      => 500,
        'number'   => 30,
        'date'     => 20,
        'textarea' => 5000,
        'select'   => 200,
        'checkbox' => 1,
        'radio'    => 200,
        'hidden'   => 200,
        'consent'  => 1,
    ];

    /**
     * Validate a single field value. Returns:
     *   ['ok' => true,  'value' => string]                 — passes
     *   ['ok' => false, 'error' => 'human readable error'] — fails
     *
     * @param array  $field   row from custom_form_fields (label, field_type, is_required, options_json, validation_json)
     * @param mixed  $raw     raw POST value (string, array for checkbox-multi)
     */
    public static function validate(array $field, $raw): array
    {
        $type     = (string) ($field['field_type'] ?? 'text');
        if ($type === 'static_text') {
            return ['ok' => true, 'value' => ''];
        }
        $required = !empty($field['is_required']);
        $label    = (string) ($field['label'] ?? 'Campo');

        // Normalize array→csv for multi-checkbox.
        if (is_array($raw)) {
            $raw = implode(', ', array_map(fn($v) => (string) $v, $raw));
        }
        $value = is_scalar($raw) ? trim((string) $raw) : '';

        // Required + consent special case.
        if ($type === 'consent') {
            $on = in_array(strtolower($value), ['1', 'on', 'true', 'yes', 'si'], true);
            if (!$on) {
                return ['ok' => false, 'error' => "Debes aceptar: $label"];
            }
            return ['ok' => true, 'value' => '1'];
        }
        if ($required && $value === '') {
            return ['ok' => false, 'error' => "Campo obligatorio: $label"];
        }
        if ($value === '') {
            // Empty + not required → store empty without further checks.
            return ['ok' => true, 'value' => ''];
        }

        // Length cap.
        $cap = self::MAX_LEN[$type] ?? 250;
        if (mb_strlen($value) > $cap) {
            return ['ok' => false, 'error' => "$label excede el máximo de $cap caracteres."];
        }

        // Type-specific validation.
        switch ($type) {
            case 'email':
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return ['ok' => false, 'error' => "$label no es un email válido."];
                }
                break;
            case 'url':
                if (!filter_var($value, FILTER_VALIDATE_URL)) {
                    return ['ok' => false, 'error' => "$label no es una URL válida."];
                }
                // Block javascript: and data: — pure paranoia.
                if (preg_match('/^(javascript|data|vbscript|file):/i', $value)) {
                    return ['ok' => false, 'error' => "$label tiene un esquema no permitido."];
                }
                break;
            case 'tel':
                // Permissive: digits, +, -, space, parens. Length already capped.
                if (!preg_match('/^[\d+\-\s()]{5,30}$/', $value)) {
                    return ['ok' => false, 'error' => "$label no parece un teléfono válido."];
                }
                break;
            case 'number':
                if (!is_numeric($value)) {
                    return ['ok' => false, 'error' => "$label debe ser numérico."];
                }
                break;
            case 'date':
                // Accept YYYY-MM-DD or anything strtotime understands.
                $t = strtotime($value);
                if ($t === false) {
                    return ['ok' => false, 'error' => "$label no es una fecha válida."];
                }
                break;
            case 'select':
            case 'radio':
                $opts = self::decodeOptions($field);
                if ($opts && !in_array($value, $opts, true)) {
                    return ['ok' => false, 'error' => "$label tiene un valor no permitido."];
                }
                break;
            case 'checkbox':
                // Single checkbox: 1/0. Multi-checkbox stored as csv (validated by length only).
                if ($value !== '0' && $value !== '1' && !str_contains($value, ',')) {
                    // Tolerate "on" / "yes" → "1"
                    $value = '1';
                }
                break;
            case 'hidden':
                // Hidden values are trusted from server-side templating only.
                // We still cap length above; nothing more.
                break;
        }

        return ['ok' => true, 'value' => $value];
    }

    /** @return string[] */
    private static function decodeOptions(array $field): array
    {
        $raw = $field['options_json'] ?? null;
        if (!is_string($raw) || $raw === '') return [];
        $data = json_decode($raw, true);
        if (!is_array($data)) return [];
        // Accept either ["a","b"] or [{label,value},…] shape.
        return array_map(function ($item) {
            if (is_array($item)) return (string) ($item['value'] ?? $item['label'] ?? '');
            return (string) $item;
        }, $data);
    }

    /** Available field types, in builder-menu order. */
    public static function availableTypes(): array
    {
        return [
            'text'        => ['label' => 'Texto corto',  'icon' => 'type'],
            'email'       => ['label' => 'Email',        'icon' => 'mail'],
            'tel'         => ['label' => 'Teléfono',     'icon' => 'phone'],
            'url'         => ['label' => 'URL',          'icon' => 'link'],
            'number'      => ['label' => 'Número',       'icon' => 'hash'],
            'date'        => ['label' => 'Fecha',        'icon' => 'calendar'],
            'textarea'    => ['label' => 'Párrafo',      'icon' => 'align-left'],
            'select'      => ['label' => 'Lista',        'icon' => 'chevron-down'],
            'checkbox'    => ['label' => 'Casilla',      'icon' => 'check-square'],
            'radio'       => ['label' => 'Opciones',     'icon' => 'circle-dot'],
            'consent'     => ['label' => 'Consentimiento (GDPR)', 'icon' => 'shield-check'],
            'hidden'      => ['label' => 'Oculto',       'icon' => 'eye-off'],
            'static_text' => ['label' => 'Texto estático / informativo', 'icon' => 'file-text'],
        ];
    }

    /**
     * Safely interpolate user-supplied form data into an email body.
     * Strips CR/LF from short values (header-injection prevention) and
     * truncates very long values for legibility.
     */
    public static function sanitizeForEmailBody(string $value, bool $isHeaderContext = false): string
    {
        // Strip CR/LF from header-context fields (sender name etc.) — the
        // #1 vector for SMTP header injection.
        if ($isHeaderContext) {
            $value = str_replace(["\r", "\n", "\0", "%0a", "%0d"], '', $value);
        }
        return mb_substr($value, 0, 2000);
    }
}
