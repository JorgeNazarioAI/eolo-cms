<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant\Controllers;

use App\Apps\EditorialAssistant\EditorialDraftService;
use App\Apps\EditorialAssistant\EditorialProposalService;
use App\Apps\EditorialAssistant\EditorialResponseValidator;
use App\Apps\EditorialAssistant\EditorialTask;
use App\Apps\EditorialAssistant\EditorialUsageLedger;
use App\Controllers\Admin\BaseAdminController;
use DomainException;

final class AssistantController extends BaseAdminController
{
    public function index(): void
    {
        $this->requireRole('EDITOR');
        $this->twig('@app_eolo_editorial_assistant/index', $this->adminLayoutData([
            'active_key' => 'app.editorial-assistant',
            'title' => 'Asistente editorial',
            'flash' => $this->flash(),
            'generate_url' => URLROOT . '/admin/apps/editorial-assistant/generate',
            'apply_url' => URLROOT . '/admin/apps/editorial-assistant/apply',
            'restore_url' => URLROOT . '/admin/apps/editorial-assistant/restore',
        ]));
    }

    public function generate(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        $reservation = 0;
        try {
            if (($_POST['confirm_send'] ?? '') !== '1') throw new DomainException('Confirma el contenido seleccionado antes de generar.');
            $task = EditorialTask::fromArray($_POST);
            if (!$task->allowedFields()) throw new DomainException('El campo elegido no admite propuestas.');
            $ledger = new EditorialUsageLedger();
            $service = new EditorialProposalService();
            $reservation = $ledger->reserve((int) $this->currentUser->id, $task, $service->estimatedCost($task));
            $proposal = $service->propose($task);
            $length = array_sum(array_map('mb_strlen', $proposal['fields']));
            $ledger->complete($reservation, (int) $this->currentUser->id, $length);
            $this->json(['ok' => true, 'request_id' => $reservation, 'proposal' => $proposal]);
        } catch (\Throwable $error) {
            if ($reservation) (new EditorialUsageLedger())->fail($reservation, (int) $this->currentUser->id);
            $message = $error instanceof DomainException ? $error->getMessage() : 'No se pudo preparar la propuesta. La edición manual sigue disponible.';
            $this->json(['ok' => false, 'message' => $message], $error instanceof DomainException ? 422 : 503);
        }
    }

    public function apply(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        $requestId = false;
        $claimed = false;
        $draftApplied = false;
        $ledger = new EditorialUsageLedger();
        try {
            $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($requestId === false) throw new DomainException('La propuesta caducó. Vuelve a generarla.');
            $reservation = $ledger->claimProposal((int) $requestId, (int) $this->currentUser->id);
            $claimed = true;
            $task = EditorialTask::fromArray($_POST);
            if ($task->task !== $reservation['task'] || $task->target !== $reservation['target_type']) {
                throw new DomainException('La propuesta ya no coincide con el contenido seleccionado.');
            }
            $targetId = $task->productId !== '' ? $task->productId : (string) $task->targetId;
            if ($reservation['target_id'] !== null && (string) $reservation['target_id'] !== $targetId) {
                throw new DomainException('El destino de la propuesta cambió.');
            }
            $context = json_decode((string) ($reservation['context_json'] ?? ''), true);
            if (!is_array($context)
                || ($context['field'] ?? null) !== $task->field
                || (int) ($context['section_id'] ?? -1) !== $task->sectionId
                || (string) ($context['section_type'] ?? '') !== $task->sectionType
                || (int) ($context['image_index'] ?? -1) !== $task->imageIndex
                || (int) ($context['version'] ?? -1) !== $task->version
                || (int) ($context['draft_version'] ?? -1) !== $task->draftVersion) {
                throw new DomainException('La propuesta pertenece a otra selección o versión del borrador.');
            }
            $submitted = json_decode((string) ($_POST['proposal_json'] ?? ''), true);
            if (!is_array($submitted)) throw new DomainException('La propuesta no tiene un formato válido.');
            $validated = (new EditorialResponseValidator())->validate($task, ['schema' => 1, 'fields' => $submitted, 'needs_verification' => []]);
            $result = (new EditorialDraftService())->apply($task, $validated['fields'], (int) $this->currentUser->id);
            $draftApplied = true;
            $ledger->accepted((int) $requestId, (int) $this->currentUser->id, $result['target_id'] ?? null);
            $this->auditModel->log($this->currentUser->id, 'EDITORIAL_AI_ACCEPT', 'editorial_ai', (int) $requestId, ['target_type' => $task->target]);
            $this->json(['ok' => true, 'result' => $result]);
        } catch (\Throwable $error) {
            if ($claimed && !$draftApplied) $ledger->releaseClaim((int) $requestId, (int) $this->currentUser->id);
            $message = $error instanceof DomainException ? $error->getMessage() : 'No se pudo guardar el borrador. La propuesta se conserva en esta pantalla.';
            $this->json(['ok' => false, 'message' => $message], $error instanceof DomainException ? 409 : 503);
        }
    }

    public function restore(): void
    {
        $this->requirePost();
        $this->requireRole('EDITOR');
        header('Cache-Control: no-store, private');
        try {
            $historyId = filter_var($_POST['history_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $version = filter_var($_POST['version'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $draftVersion = filter_var($_POST['draft_version'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($historyId === false || $version === false || $draftVersion === false) throw new DomainException('No se pudo verificar la versión del borrador.');
            $result = (new EditorialDraftService())->restore((int) $historyId, (int) $this->currentUser->id, (int) $version, (int) $draftVersion);
            $this->auditModel->log($this->currentUser->id, 'EDITORIAL_AI_RESTORE', 'editorial_ai', (int) $historyId);
            $this->json(['ok' => true, 'result' => $result]);
        } catch (\Throwable $error) {
            $message = $error instanceof DomainException ? $error->getMessage() : 'No se pudo restaurar la versión anterior.';
            $this->json(['ok' => false, 'message' => $message], $error instanceof DomainException ? 409 : 503);
        }
    }
}
