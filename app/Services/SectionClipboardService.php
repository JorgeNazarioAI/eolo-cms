<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\SectionMedia;
use App\Core\SectionSchema;
use App\Core\ResponsiveDesign;
use App\Models\MediaModel;
use DomainException;

/** Validates untrusted section clipboard data before adding it to a page draft. */
final class SectionClipboardService
{
    public function __construct(private readonly MediaModel $media = new MediaModel()) {}

    public function validate(string $json): array
    {
        if ($json === '' || strlen($json) > 500000) throw new DomainException('El contenido copiado está vacío o supera el tamaño permitido.');
        try { $source = json_decode($json, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new DomainException('El contenido copiado no es JSON válido.'); }
        $type = (string) ($source['type'] ?? '');
        if (!SectionSchema::isPersistable($type) || !is_array($source['content'] ?? null) || !is_array($source['settings'] ?? null)) {
            throw new DomainException('La sección copiada no coincide con un contrato activo.');
        }
        if (SectionSchema::isKnown($type)) {
            [$content, $settings, $errors] = SectionSchema::validate($type, $source['content'], $source['settings']);
            if ($errors) throw new DomainException('Corrige la sección original antes de copiarla.');
        } else {
            // Preserve absent-Provider payloads as inert JSON. Never interpret
            // an unregistered type as a template, resource or executable hook.
            $content = $source['content'];
            $settings = $source['settings'];
        }
        if (array_key_exists('responsive_design', $settings)) {
            $design = ResponsiveDesign::normalize($settings['responsive_design'], $invalid);
            if ($invalid) throw new DomainException('Los ajustes responsive copiados no son válidos.');
            if ($design) $settings['responsive_design'] = $design;
            else unset($settings['responsive_design']);
        }
        $ids = SectionMedia::idsFrom([$content, $settings]);
        if (count($ids) > 100) throw new DomainException('La sección contiene demasiadas referencias a medios.');
        if ($ids) {
            $available = $this->media->findByIds($ids);
            foreach ($ids as $id) {
                if (empty($available[$id]) || !empty($available[$id]->deleted_at)) {
                    throw new DomainException('La sección contiene un medio que ya no está disponible.');
                }
            }
        }
        return ['type' => $type, 'content' => $content, 'settings' => $settings];
    }
}
