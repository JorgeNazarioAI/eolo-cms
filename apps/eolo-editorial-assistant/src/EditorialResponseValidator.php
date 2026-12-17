<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use DomainException;

final class EditorialResponseValidator
{
    public function validate(EditorialTask $task, array $response): array
    {
        if (array_diff(array_keys($response), ['schema', 'fields', 'needs_verification'])
            || ($response['schema'] ?? null) !== 1
            || !is_array($response['fields'] ?? null)
            || !is_array($response['needs_verification'] ?? null)) {
            throw new DomainException('El proveedor devolvió una estructura no admitida.');
        }
        $allowed = $task->allowedFields();
        if (!$allowed) throw new DomainException('Ese campo no admite propuestas editoriales.');
        $limits = [
            'title' => 255, 'excerpt' => 1000, 'seo_meta_title' => 255, 'seo_meta_description' => 320,
            'summary' => 500, 'description' => 20000, 'features' => 4000, 'alt' => 255,
        ];
        $fields = [];
        foreach ($response['fields'] as $field => $value) {
            if (!is_string($field) || !in_array($field, $allowed, true) || !is_string($value)
                || mb_strlen($value) > ($limits[$field] ?? EditorialQuota::MAX_OUTPUT_CHARS)
                || preg_match('/<(?:script|iframe|object|embed|form|svg)\b|\bon[a-z]+\s*=|javascript\s*:/i', $value)) {
                throw new DomainException('La respuesta contiene un campo o contenido no permitido.');
            }
            $fields[$field] = trim($value);
        }
        if (count($fields) > count($allowed)) throw new DomainException('La respuesta supera el número de campos autorizado.');
        if (array_sum(array_map('mb_strlen', $fields)) > EditorialQuota::MAX_OUTPUT_CHARS) throw new DomainException('La respuesta supera el tamaño máximo total.');
        $notes = [];
        foreach (array_slice($response['needs_verification'], 0, 10) as $note) {
            if (!is_string($note) || mb_strlen($note) > 300) throw new DomainException('El proveedor devolvió una nota inválida.');
            $notes[] = trim(strip_tags($note));
        }
        return ['schema' => 1, 'fields' => $fields, 'needs_verification' => $notes];
    }
}
