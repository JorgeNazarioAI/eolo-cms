<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant\Controllers;

use App\Apps\EditorialAssistant\GuidedSiteBatchService;
use App\Apps\EditorialAssistant\GuidedSiteCopy;
use App\Controllers\Admin\BaseAdminController;
use App\Core\LanguageService;
use DomainException;

final class GuidedSiteController extends BaseAdminController
{
    public function index(): void
    {
        $this->requireRole('EDITOR');
        $flashMessage = isset($_GET['flash_msg']) && is_string($_GET['flash_msg'])
            ? mb_substr($_GET['flash_msg'], 0, 240)
            : '';
        $this->render(
            isset($_GET['batch']) ? trim((string) $_GET['batch']) : null,
            $flashMessage !== ''
                ? ['kind' => (($_GET['flash_kind'] ?? '') === 'error' ? 'error' : 'success'), 'message' => $flashMessage]
                : null,
        );
    }

    public function saveBrief(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $uuid = trim((string) ($_POST['batch_uuid'] ?? '')) ?: null;
        try {
            $batch = (new GuidedSiteBatchService())->saveBrief(
                (int) $this->currentUser->id,
                $_POST,
                (string) ($_POST['idempotency_key'] ?? ''),
                $uuid,
                $this->positiveInt($_POST['version'] ?? 0),
            );
            $this->redirectToBatch((string) $batch['batch_uuid'], 'success', 'El encargo se guardó cifrado.');
        } catch (\Throwable $error) {
            $this->render($uuid, $this->feedback($error), $_POST);
        }
    }

    public function buildPlan(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $uuid = (string) ($_POST['batch_uuid'] ?? '');
        try {
            $batch = (new GuidedSiteBatchService())->createPlan($uuid, (int) $this->currentUser->id, (string) ($_POST['recipe_id'] ?? ''), $this->positiveInt($_POST['version'] ?? 0));
            $this->redirectToBatch((string) $batch['batch_uuid'], 'success', 'Mapa preparado; revisa rutas, páginas y textos.');
        } catch (\Throwable $error) {
            $this->render($uuid, $this->feedback($error));
        }
    }

    public function savePlan(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $uuid = (string) ($_POST['batch_uuid'] ?? '');
        try {
            $batch = (new GuidedSiteBatchService())->savePlan($uuid, (int) $this->currentUser->id, $this->positiveInt($_POST['version'] ?? 0), (array) ($_POST['plan'] ?? []));
            $this->redirectToBatch((string) $batch['batch_uuid'], 'success', 'Se guardaron los cambios del mapa para revisarlos.');
        } catch (\Throwable $error) {
            $this->render($uuid, $this->feedback($error));
        }
    }

    public function apply(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $uuid = (string) ($_POST['batch_uuid'] ?? '');
        $service = new GuidedSiteBatchService();
        try {
            if (($_POST['confirm_apply'] ?? '') !== '1') throw new DomainException('Confirma la creación de los borradores antes de continuar.');
            $batch = $service->read($uuid, (int) $this->currentUser->id);
            if (!$batch) throw new DomainException('No se encontró el lote.');
            if ($batch['state'] !== 'applied') {
                if ($this->positiveInt($_POST['version'] ?? 0) !== (int) $batch['version']) {
                    throw new DomainException('El mapa cambió en otra sesión. Recarga y revisa las diferencias antes de aplicar.');
                }
                $batch = $service->savePlan($uuid, (int) $this->currentUser->id, (int) $batch['version'], (array) ($_POST['plan'] ?? []));
            }
            $canStage = $this->userModel->hasPermission($this->currentUser->role, 'CLIENT_ADMIN');
            $batch = $service->apply(
                $uuid,
                (int) $this->currentUser->id,
                (int) $batch['version'],
                ($_POST['include_contact_details'] ?? '') === '1',
                $canStage && ($_POST['stage_identity'] ?? '') === '1',
            );
            $this->redirectToBatch($uuid, 'success', 'Los borradores están listos. No se publicó contenido.');
        } catch (\Throwable $error) {
            $this->render($uuid, $this->feedback($error));
        }
    }

    public function rollback(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        $uuid = (string) ($_POST['batch_uuid'] ?? '');
        try {
            (new GuidedSiteBatchService())->rollback($uuid, (int) $this->currentUser->id, $this->positiveInt($_POST['version'] ?? 0));
            $this->redirectToBatch($uuid, 'success', 'El lote se recuperó sin tocar páginas ajenas.');
        } catch (\Throwable $error) {
            $this->render($uuid, $this->feedback($error));
        }
    }

    private function render(?string $uuid = null, ?array $feedback = null, array $oldBrief = []): void
    {
        header('Cache-Control: no-store, private');
        $service = new GuidedSiteBatchService();
        $language = (string) LanguageService::getCurrentLang();
        $missingSchema = $service->missingSchema();
        $schemaReady = $missingSchema === [];
        $batch = $schemaReady && $uuid !== null && $uuid !== '' ? $service->read($uuid, (int) $this->currentUser->id) : null;
        if ($uuid !== null && $uuid !== '' && !$batch && $feedback === null) {
            $feedback = ['kind' => 'error', 'message' => 'No se encontró ese encargo guardado.'];
        }
        $recipes = $schemaReady ? $service->catalog($language) : [];
        if ($batch) $recipes = array_values(array_filter($recipes, static fn (array $recipe): bool => $recipe['sector'] === ($batch['brief']['sector'] ?? '')));
        $this->twig('@app_eolo_editorial_assistant/guided', $this->adminLayoutData([
            'active_key' => 'app.guided-site',
            'title' => GuidedSiteCopy::labels($language)['title'],
            'ui' => GuidedSiteCopy::labels($language),
            'language' => $language,
            'batch' => $batch,
            'batches' => $schemaReady ? $service->listForUser((int) $this->currentUser->id) : [],
            'recipes' => $recipes,
            'feedback' => $feedback,
            'old_brief' => $oldBrief,
            'schema_ready' => $schemaReady,
            'missing_schema' => $missingSchema,
            'request_key' => bin2hex(random_bytes(32)),
            'can_stage_identity' => $this->userModel->hasPermission($this->currentUser->role, 'CLIENT_ADMIN'),
            'save_brief_url' => URLROOT . '/admin/apps/editorial-assistant/guided/save-brief',
            'build_map_url' => URLROOT . '/admin/apps/editorial-assistant/guided/build-map',
            'save_map_url' => URLROOT . '/admin/apps/editorial-assistant/guided/save-map',
            'apply_url' => URLROOT . '/admin/apps/editorial-assistant/guided/apply',
            'rollback_url' => URLROOT . '/admin/apps/editorial-assistant/guided/rollback',
        ]));
    }

    private function positiveInt(mixed $value): int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $parsed === false ? 0 : (int) $parsed;
    }

    private function feedback(\Throwable $error): array
    {
        $known = $error instanceof DomainException;
        return ['kind' => 'error', 'message' => $known ? $error->getMessage() : 'No se pudo completar el paso. El encargo guardado sigue disponible para volver a intentarlo.'];
    }

    private function redirectToBatch(string $uuid, string $kind, string $message): never
    {
        header('Location: ' . URLROOT . '/admin/apps/editorial-assistant/guided?batch=' . rawurlencode($uuid)
            . '&flash_kind=' . rawurlencode($kind) . '&flash_msg=' . rawurlencode($message));
        exit;
    }
}
