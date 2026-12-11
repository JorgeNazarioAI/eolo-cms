<?php
namespace App\Apps\EoloCrm\Models;

use App\Core\Database;

/**
 * Campos personalizados del CRM (Fase 3). Modelo clave-valor:
 *   • app_crm_custom_fields — definiciones (label, tipo, opciones, orden)
 *   • app_crm_lead_values   — valor de cada campo por lead
 */
final class CustomFieldModel
{
    public const FIELDS = 'app_crm_custom_fields';
    public const VALUES = 'app_crm_lead_values';
    public const TYPES  = ['text', 'textarea', 'number', 'date', 'select', 'checkbox'];

    /** ¿Existe el esquema de campos personalizados? (degradación si no migrado). */
    public function supported(): bool
    {
        try {
            return (bool) Database::getInstance()->getPdo()
                ->query("SHOW TABLES LIKE '" . self::FIELDS . "'")->fetch();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Todas las definiciones, ordenadas. @return object[] */
    public function all(): array
    {
        if (!$this->supported()) {
            return [];
        }
        $db = Database::getInstance();
        $db->query('SELECT * FROM ' . self::FIELDS . ' ORDER BY sort_order ASC, id ASC');
        return $db->resultSet() ?: [];
    }

    public function find(int $id): ?object
    {
        $db = Database::getInstance();
        $db->query('SELECT * FROM ' . self::FIELDS . ' WHERE id = :id LIMIT 1');
        $db->bind(':id', $id);
        return $db->single() ?: null;
    }

    /** Crea o actualiza una definición. Devuelve el id, o 0 en error. */
    public function save(?int $id, string $label, string $type, string $options, int $sort): int
    {
        if (!in_array($type, self::TYPES, true)) {
            $type = 'text';
        }
        $db = Database::getInstance();

        if ($id) {
            $db->query('UPDATE ' . self::FIELDS . ' SET label = :label, type = :type, options = :options, sort_order = :sort WHERE id = :id');
            $db->bind(':label', $label);
            $db->bind(':type', $type);
            $db->bind(':options', $options !== '' ? $options : null);
            $db->bind(':sort', $sort);
            $db->bind(':id', $id);
            $db->execute();
            return $id;
        }

        // Calcular el slug ANTES de preparar el INSERT: uniqueSlug() usa el
        // mismo statement compartido del singleton y, si se llamara después de
        // query(INSERT), lo sobrescribiría con su SELECT interno.
        $slug = $this->uniqueSlug($label);
        $db->query('INSERT INTO ' . self::FIELDS . ' (slug, label, type, options, sort_order) VALUES (:slug, :label, :type, :options, :sort)');
        $db->bind(':slug', $slug);
        $db->bind(':label', $label);
        $db->bind(':type', $type);
        $db->bind(':options', $options !== '' ? $options : null);
        $db->bind(':sort', $sort);
        return $db->execute() ? (int) $db->lastInsertId() : 0;
    }

    public function delete(int $id): bool
    {
        $db = Database::getInstance();
        $db->query('DELETE FROM ' . self::FIELDS . ' WHERE id = :id');
        $db->bind(':id', $id);
        return $db->execute();
    }

    /**
     * Valores de un lead indexados por field_id.
     * @return array<int,string>
     */
    public function valuesForLead(int $leadId): array
    {
        if (!$this->supported()) {
            return [];
        }
        $db = Database::getInstance();
        $db->query('SELECT field_id, value FROM ' . self::VALUES . ' WHERE lead_id = :lid');
        $db->bind(':lid', $leadId);
        $out = [];
        foreach ($db->resultSet() ?: [] as $r) {
            $out[(int) $r->field_id] = (string) $r->value;
        }
        return $out;
    }

    /**
     * Definiciones + el valor actual de cada una para un lead concreto.
     * Útil para pintar el formulario de detalle.
     * @return array<int,array{id:int,slug:string,label:string,type:string,options:?string,value:string}>
     */
    public function fieldsWithValues(int $leadId): array
    {
        $values = $this->valuesForLead($leadId);
        $out = [];
        foreach ($this->all() as $f) {
            $out[] = [
                'id'      => (int) $f->id,
                'slug'    => $f->slug,
                'label'   => $f->label,
                'type'    => $f->type,
                'options' => $f->options,
                'value'   => $values[(int) $f->id] ?? '',
            ];
        }
        return $out;
    }

    /**
     * Upsert de varios valores de un lead. $map = [field_id => value].
     */
    public function setValues(int $leadId, array $map): void
    {
        if (!$this->supported() || !$map) {
            return;
        }
        $valid = array_column($this->all(), null, 'id'); // id => def
        $db = Database::getInstance();
        foreach ($map as $fieldId => $value) {
            $fieldId = (int) $fieldId;
            if (!isset($valid[$fieldId])) {
                continue; // ignora ids inexistentes
            }
            $db->query('INSERT INTO ' . self::VALUES . ' (lead_id, field_id, value) VALUES (:lid, :fid, :val)
                        ON DUPLICATE KEY UPDATE value = :val2');
            $db->bind(':lid', $leadId);
            $db->bind(':fid', $fieldId);
            $db->bind(':val', (string) $value);
            $db->bind(':val2', (string) $value);
            $db->execute();
        }
    }

    /** Genera un slug único a partir de la etiqueta. */
    private function uniqueSlug(string $label): string
    {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $label), '_'));
        if ($base === '') {
            $base = 'campo';
        }
        $slug = $base;
        $i = 2;
        $db = Database::getInstance();
        while (true) {
            $db->query('SELECT 1 FROM ' . self::FIELDS . ' WHERE slug = :s LIMIT 1');
            $db->bind(':s', $slug);
            if (!$db->single()) {
                return $slug;
            }
            $slug = $base . '_' . $i++;
        }
    }
}
