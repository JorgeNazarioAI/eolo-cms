<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\PageBuilderPresenter;
use App\Core\SectionSchema;
use App\Models\PageModel;
use App\Models\ReusableSectionModel;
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

        [$content, $settings, $errors] = SectionSchema::validateEdit(
            $section->type,
            $input->content,
            $input->settings,
            (array) $section->content,
            (array) $section->settings,
        );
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
