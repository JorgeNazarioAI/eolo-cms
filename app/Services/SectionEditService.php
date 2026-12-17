<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\PageBuilderPresenter;
use App\Core\SectionSchema;
use App\Models\PageModel;
use App\Models\ReusableSectionModel;
use App\Models\SettingsModel;
use DomainException;

final class SectionEditService
{
    public function __construct(
        private readonly PageRevisionService $revisions,
        private readonly PageModel $pages,
    ) {
    }

    public function find(int $pageId, int $id): ?object
    {
        if (!$pageId || !$this->pages->findById($pageId)) {
            return null;
        }
        foreach ($this->revisions->sectionObjects($this->revisions->working($pageId)) as $section) {
            if ((int) $section->id === $id) {
                return $section;
            }
        }
        return null;
    }

    public function save(SectionEditInput $input): SectionEditResult
    {
        $section = $this->find($input->pageId, $input->sectionId);
        if (!$section) {
            return new SectionEditResult(message: 'Sección no encontrada.', errorCode: 404);
        }
        if (!SectionSchema::isKnown($section->type)) {
            return new SectionEditResult(message: 'El tipo de sección no está disponible.', errorCode: 422,
                errors: ['type' => 'Activa la aplicación correspondiente antes de editar.']);
        }

        $colorLibrary = in_array(SectionSchema::canonicalType($section->type), ['two_column','product_catalog'], true)
            && SectionSchema::colorRefs($input->settings['color_refs'] ?? null)
            ? BrandColorLibrary::load(new SettingsModel())
            : [];
        [$content, $settings, $errors] = SectionSchema::validateEdit(
            $section->type,
            $input->content,
            $input->settings,
            (array) $section->content,
            (array) $section->settings,
            $colorLibrary,
        );
        $submittedDesign = $input->settings['responsive_design'] ?? null;
        $storedDesign = ((array) $section->settings)['responsive_design'] ?? null;
        unset($settings['responsive_design'], $settings['responsive_design_present']);
        if (array_key_exists('responsive_design_present', $input->settings)) {
            $design = \App\Core\ResponsiveDesign::normalize($submittedDesign ?? [], $invalidDesign);
            $imageIds = \App\Core\SectionMedia::idsFrom($design);
            if ($imageIds) {
                $images = (new \App\Models\MediaModel())->findByIds($imageIds);
                foreach ($imageIds as $id) {
                    if (\App\Core\ResponsiveDesign::imageUrl($images[$id] ?? null) === null) $invalidDesign = true;
                }
            }
            if ($invalidDesign) $errors['responsive_design'] = 'Revisa los valores de diseño responsive.';
            if ($design) $settings['responsive_design'] = $design;
        } elseif ($storedDesign !== null) {
            $settings['responsive_design'] = $storedDesign;
        }
        if ($errors) {
            return new SectionEditResult(message: reset($errors), errorCode: 422, errors: $errors);
        }

        $result = $this->revisions->mutateWorking(
            $input->pageId,
            $input->authorId,
            $input->expectedVersion,
            function (array &$draft) use ($input, $content, $settings): SectionEditResult {
                foreach ($draft['sections'] as &$row) {
                    if ((int) $row['id'] !== $input->sectionId) {
                        continue;
                    }
                    if (!empty($row['deleted_at'])) {
                        throw new DomainException('Restaura primero la sección.');
                    }
                    return $this->saveSection($draft['sections'], $row, $content, $settings, $input);
                }
                throw new DomainException('La sección no existe en esta versión de trabajo.');
            },
            $input->revisionKind,
        );
        return $result['ok'] ? $result['value'] : new SectionEditResult(
            message: $result['message'] ?? null,
            conflict: $result['conflict'] ?? false,
            errorCode: $result['code'] ?? 500,
        );
    }

    private function saveSection(
        array &$sections,
        array &$row,
        array $content,
        array $settings,
        SectionEditInput $input,
    ): SectionEditResult {
        $contentJson = json_encode($content, JSON_THROW_ON_ERROR);
        $settingsJson = json_encode($settings, JSON_THROW_ON_ERROR);
        $isGlobal = !empty($row['reusable_id']) && $input->scope !== 'page';
        $refreshForm = $isGlobal && $input->scope === 'latest';

        if ($isGlobal) {
            if (!in_array($input->scope, ['latest', 'shared'], true)) {
                throw new DomainException('Elige el alcance de la edición global.');
            }
            $block = (new ReusableSectionModel())->getById((int) $row['reusable_id']);
            if (!$block) {
                throw new DomainException('El bloque ya no está en la biblioteca. Guarda una copia para esta página.');
            }
            foreach ($sections as &$ref) {
                if ((int) ($ref['reusable_id'] ?? 0) !== (int) $block->id) {
                    continue;
                }
                PageRevisionService::attachGlobal($ref, (array) $block);
                if (!$refreshForm) {
                    $ref['content_json'] = $contentJson;
                    $ref['settings_json'] = $settingsJson;
                    $ref['global_pending'] = true;
                }
            }
            unset($ref);
            $message = $refreshForm
                ? 'Versión compartida actual incorporada al borrador.'
                : 'Cambio global guardado en el borrador; se aplicará al publicar.';
        } else {
            if (!empty($row['reusable_id'])) {
                PageRevisionService::detachGlobal($row);
            }
            $row['content_json'] = $contentJson;
            $row['settings_json'] = $settingsJson;
            $message = 'Sección guardada en el borrador.';
        }

        $savedContent = SectionSchema::displayContent($row['type'], (object) json_decode($row['content_json']));
        return new SectionEditResult(
            version: $input->expectedVersion + 1,
            message: $message,
            label: PageBuilderPresenter::sectionLabel($row['type'], $savedContent),
            isGlobal: $isGlobal,
            refreshForm: $refreshForm,
        );
    }
}
