<?php
namespace App\Apps\EoloCrm\Helpers;

use App\Models\FormModel;

/**
 * Mapea los datos de un envío de formulario (data_json, claves dinámicas que
 * define cada cliente) a los campos del CRM: nombre, correo y teléfono.
 *
 * Estrategia en dos capas:
 *   1. Por TIPO de campo, usando la definición del formulario (custom_form_fields).
 *      Es la fuente de verdad: un campo `email`/`tel` se mapea sin ambigüedad.
 *   2. Respaldo por REGEX sobre la clave/etiqueta cuando el tipo es genérico
 *      (text), porque el cliente pudo nombrar el campo "Tu correo" siendo text.
 *
 * Es código puro (sin estado): fácil de cubrir con tests unitarios pasando un
 * array de campos simulados.
 */
final class LeadParser
{
    private const RX_EMAIL = '/(e-?mail|correo)/i';
    private const RX_PHONE = '/(tel[eé]fono|phone|celular|m[oó]vil|whats\s*app)/i';
    private const RX_NAME  = '/(nombre|name|contacto|empresa|company)/i';

    /**
     * @param array  $clean  Datos validados del envío: field_key => valor escalar.
     * @param object $form    Registro del formulario (necesita ->id, ->title).
     * @return array{title:string,name:?string,email:?string,phone:?string}
     */
    public static function map(array $clean, $form): array
    {
        $fields = self::loadFieldMeta($form);

        $name = $email = $phone = null;

        foreach ($clean as $key => $val) {
            if (!is_scalar($val)) {
                continue;
            }
            $val = trim((string) $val);
            if ($val === '') {
                continue;
            }

            $meta  = $fields[$key] ?? null;
            $type  = $meta['type'] ?? '';
            $label = $meta['label'] ?? (string) $key;
            $hay   = $key . ' ' . $label; // pajar para los regex

            // ── Capa 1: por tipo de campo ────────────────────────────────
            if ($email === null && $type === 'email') {
                $email = $val;
                continue;
            }
            if ($phone === null && ($type === 'tel' || $type === 'phone')) {
                $phone = $val;
                continue;
            }

            // ── Capa 2: respaldo por regex sobre clave/etiqueta ──────────
            if ($email === null && (preg_match(self::RX_EMAIL, $hay) || filter_var($val, FILTER_VALIDATE_EMAIL))) {
                $email = $val;
            } elseif ($phone === null && preg_match(self::RX_PHONE, $hay)) {
                $phone = $val;
            } elseif ($name === null && preg_match(self::RX_NAME, $hay)) {
                $name = $val;
            }
        }

        $formTitle = isset($form->title) && $form->title !== '' ? (string) $form->title : 'Formulario';

        return [
            'title' => 'Consulta: ' . $formTitle,
            'name'  => $name,
            'email' => $email,
            'phone' => $phone,
        ];
    }

    /**
     * Devuelve un índice field_key => ['type'=>..,'label'=>..] a partir de la
     * definición del formulario. Defensivo: si no se pueden cargar los campos,
     * el parseo sigue funcionando solo con la capa de regex.
     *
     * @return array<string,array{type:string,label:string}>
     */
    private static function loadFieldMeta($form): array
    {
        $formId = isset($form->id) ? (int) $form->id : 0;
        if ($formId <= 0) {
            return [];
        }

        try {
            $fields = (new FormModel())->listFields($formId);
        } catch (\Throwable $e) {
            return [];
        }

        $index = [];
        foreach ($fields as $f) {
            $key = $f->field_key ?? null;
            if ($key === null) {
                continue;
            }
            $index[$key] = [
                'type'  => strtolower((string) ($f->field_type ?? '')),
                'label' => (string) ($f->label ?? $f->field_label ?? $key),
            ];
        }
        return $index;
    }
}
