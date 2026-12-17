<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant\Controllers;

use App\Apps\EditorialAssistant\VisualProposalService;
use App\Controllers\Admin\BaseAdminController;
use App\Core\Database;
use App\Models\MediaModel;
use DomainException;
use PDO;

final class VisualAssistantController extends BaseAdminController
{
    public function index(): void
    {
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        $pdo = Database::getInstance()->getPdo();
        $pages = $pdo->query('SELECT id,title FROM pages WHERE deleted_at IS NULL ORDER BY title,id LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
        $media = [];
        foreach ((new MediaModel())->getAll(null, 'image') ?: [] as $row) {
            if (empty($row->deleted_at) && ($row->kind ?? '') === 'image') {
                $media[] = ['id' => (int) $row->id, 'title' => trim((string) ($row->title ?? '')) ?: 'Imagen #' . (int) $row->id, 'url' => (string) (($row->thumb_url ?? '') ?: ($row->url ?? ''))];
            }
        }
        $sectionTypes = [];
        foreach (\App\Core\SectionSchema::definitions() as $type => $definition) {
            if (\App\Core\SectionSchema::isOffered((string) $type) && !empty($definition['contract']['proposal_text_fields'])) {
                $sectionTypes[] = ['value' => (string) $type, 'label' => (string) ($definition['label'] ?? $type)];
            }
        }
        $proposal = null;
        $batch = null;
        $proposalMedia = [];
        $service = new VisualProposalService();
        $proposalId = filter_var($_GET['proposal_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $batchId = filter_var($_GET['batch_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($proposalId !== false && $proposalId !== null) $proposal = $service->readProposal((int) $proposalId, (int) $this->currentUser->id);
        if (is_array($proposal)) {
            $selectedIds = array_map('intval', (array) ($proposal['selected_media_ids'] ?? []));
            $logoId = (int) ($proposal['logo_media_id'] ?? 0);
            $selectedIds = array_values(array_filter($selectedIds, static fn (int $id): bool => $id !== $logoId));
            $proposalMedia = array_values(array_filter($media, static fn (array $item): bool => in_array((int) $item['id'], $selectedIds, true)));
            $availableMediaIds = array_map('intval', array_column($proposalMedia, 'id'));
            foreach ($proposal['section_operations'] ?? [] as &$operation) {
                if (!is_array($operation)) continue;
                $operation['proposal_media_fields'] = array_values((array) (\App\Core\SectionSchema::definition((string) ($operation['type'] ?? ''))['contract']['proposal_media_fields'] ?? []));
                $operation['unavailable_media_fields'] = [];
                foreach ($operation['proposal_media_fields'] as $field) {
                    $value = $operation['after_content'][$field] ?? null;
                    if ($value !== null && !in_array((int) $value, $availableMediaIds, true)) $operation['unavailable_media_fields'][] = $field;
                }
            }
            unset($operation);
        }
        if ($batchId !== false && $batchId !== null) $batch = $service->readBatch((int) $batchId, (int) $this->currentUser->id);
        $flashKind = $_GET['flash_kind'] ?? '';
        $flash = $flashKind ? [
            'kind' => in_array($flashKind, ['success', 'error', 'warning'], true) ? $flashKind : 'info',
            'msg' => (string) ($_GET['flash_msg'] ?? ''),
        ] : null;

        $this->twig('@app_eolo_editorial_assistant/visual', $this->adminLayoutData([
            'active_key' => 'app.editorial-assistant',
            'title' => 'Identidad visual y secciones',
            'pages' => $pages,
            'media' => $media,
            'section_types' => $sectionTypes,
            'proposal' => $proposal,
            'proposal_media' => $proposalMedia,
            'batch' => $batch,
            'proposal_id' => $proposalId === false || $proposalId === null ? '' : (int) $proposalId,
            'batch_id' => $batchId === false || $batchId === null ? '' : (int) $batchId,
            'request_nonce' => bin2hex(random_bytes(16)),
            'can_stage_identity' => $this->userModel->hasPermission($this->currentUser->role, 'CLIENT_ADMIN'),
            'generate_url' => URLROOT . '/admin/apps/editorial-assistant/visual/generate',
            'apply_url' => URLROOT . '/admin/apps/editorial-assistant/visual/apply',
            'stage_identity_url' => URLROOT . '/admin/apps/editorial-assistant/visual/identity',
            'undo_url' => URLROOT . '/admin/apps/editorial-assistant/visual/undo',
            'cancel_url' => URLROOT . '/admin/apps/editorial-assistant/visual/cancel',
            'flash' => $flash,
        ]));
    }

    public function generate(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try {
            $id = (new VisualProposalService())->generate($_POST, (int) $this->currentUser->id);
            if ($this->wantsJson()) {
                $this->json(['ok' => true, 'url' => URLROOT . '/admin/apps/editorial-assistant/visual?proposal_id=' . $id], 200);
                return;
            }
            $this->redirect('/admin/apps/editorial-assistant/visual?proposal_id=' . $id . '&flash_kind=success&flash_msg=' . rawurlencode('Propuesta local creada. Revisa cada cambio antes de aceptarlo.'));
        } catch (DomainException $error) {
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'message' => $error->getMessage()], 422);
                return;
            }
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode($error->getMessage()));
        } catch (\Throwable $error) {
            app_log('[visual assistant] generation failed: ' . $error->getMessage());
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'message' => 'No se pudo crear la propuesta. La edición manual sigue disponible.'], 503);
                return;
            }
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode('No se pudo crear la propuesta. La edición manual sigue disponible.'));
        }
    }

    public function cancel(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        try {
            $nonce = is_string($_POST['request_nonce'] ?? null) ? $_POST['request_nonce'] : '';
            $cancelled = (new \App\Apps\EditorialAssistant\VisualProposalQuota())->cancelByNonce((int) $this->currentUser->id, $nonce);
            $this->json(['ok' => true, 'cancelled' => $cancelled], 200);
        } catch (\Throwable $error) {
            app_log('[visual assistant] cancellation failed: ' . $error->getMessage());
            $this->json(['ok' => false, 'cancelled' => false], 503);
        }
    }

    public function applySections(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        try {
            $proposalId = $this->positiveId($_POST['proposal_id'] ?? null);
            $operationIds = $_POST['operation_ids'] ?? [];
            $edits = $_POST['edits'] ?? [];
            $settings = $_POST['settings'] ?? [];
            if (!is_array($operationIds) || !is_array($edits) || !is_array($settings)) throw new DomainException('La selección de operaciones no es válida.');
            $result = (new VisualProposalService())->applySections($proposalId, (int) $this->currentUser->id, $operationIds, $edits, $settings);
            $this->auditModel->log($this->currentUser->id, 'VISUAL_ASSISTANT_APPLY', 'visual_assistant', $proposalId, ['batch_id' => $result['batch_id']]);
            $this->redirect('/admin/apps/editorial-assistant/visual?proposal_id=' . $proposalId . '&batch_id=' . (int) $result['batch_id'] . '&flash_kind=success&flash_msg=' . rawurlencode('Las secciones aceptadas se guardaron en el borrador. No se publicó ningún cambio.'));
        } catch (DomainException $error) {
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode($error->getMessage()));
        } catch (\Throwable $error) {
            app_log('[visual assistant] section batch failed: ' . $error->getMessage());
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode('No se pudo aplicar el lote completo. La propuesta sigue disponible.'));
        }
    }

    public function stageIdentity(): void
    {
        $this->requirePost();
        $this->requireRole('CLIENT_ADMIN');
        header('Cache-Control: no-store, private');
        try {
            $proposalId = $this->positiveId($_POST['proposal_id'] ?? null);
            $selection = $_POST['identity_selection'] ?? [];
            if (!is_array($selection)) throw new DomainException('La selección de identidad no es válida.');
            (new VisualProposalService())->stageIdentity($proposalId, (int) $this->currentUser->id, $selection);
            $this->auditModel->log($this->currentUser->id, 'VISUAL_ASSISTANT_IDENTITY_DRAFT', 'visual_assistant', $proposalId);
            $this->redirect('/admin/apps/editorial-assistant/visual?proposal_id=' . $proposalId . '&flash_kind=success&flash_msg=' . rawurlencode('Los tokens elegidos quedaron en un borrador de identidad para revisión.'));
        } catch (DomainException $error) {
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode($error->getMessage()));
        } catch (\Throwable $error) {
            app_log('[visual assistant] identity draft failed: ' . $error->getMessage());
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode('No se pudo guardar el borrador de identidad. Los valores activos no cambiaron.'));
        }
    }

    public function undo(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        try {
            $batchId = $this->positiveId($_POST['batch_id'] ?? null);
            (new VisualProposalService())->restoreBatch($batchId, (int) $this->currentUser->id);
            $this->auditModel->log($this->currentUser->id, 'VISUAL_ASSISTANT_UNDO', 'visual_assistant', $batchId);
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=success&flash_msg=' . rawurlencode('El lote completo se recuperó en los borradores.'));
        } catch (DomainException $error) {
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode($error->getMessage()));
        } catch (\Throwable $error) {
            app_log('[visual assistant] batch restore failed: ' . $error->getMessage());
            $this->redirect('/admin/apps/editorial-assistant/visual?flash_kind=error&flash_msg=' . rawurlencode('No se pudo recuperar el lote completo.'));
        }
    }

    private function positiveId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) throw new DomainException('La propuesta o el lote ya no están disponibles.');
        return (int) $id;
    }

    private function redirect(string $path): never
    {
        header('Location: ' . URLROOT . $path, true, 303);
        exit;
    }
}
