<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

/** Per-operation undo/redo over structure only; later text edits stay intact. */
final class PageCompositionHistoryService
{
    private PageRevisionService $revisions;
    private PageCompositionService $composition;
    private PDO $pdo;

    public function __construct(?Database $db = null)
    {
        $db ??= Database::getInstance();
        $this->pdo = $db->getPdo();
        $this->revisions = new PageRevisionService($db);
        $this->composition = new PageCompositionService();
    }

    public function mutate(int $pageId, int $userId, int $version, callable $change): array
    {
        if (!PageCompositionSchema::historyAvailable($this->pdo)) {
            // Existing installations keep their historical flat workflow
            // until the explicitly-run additive migration is installed.
            return $this->revisions->mutateWorking($pageId, $userId, $version, $change, 'manual');
        }
        $before = null;
        $after = null;
        return $this->revisions->mutateWorking(
            $pageId,
            $userId,
            $version,
            function (array &$draft) use ($change, &$before, &$after) {
                $before = $this->composition->structureJson($draft['sections'] ?? []);
                $value = $change($draft);
                $this->composition->assertValid($draft['sections'] ?? []);
                $after = $this->composition->structureJson($draft['sections'] ?? []);
                return $value;
            },
            'manual',
            function (array $draft, mixed $value, int $nextVersion, PDO $pdo) use ($pageId, $userId, &$before, &$after): void {
                if ($before === $after) return;
                // A new structural edit starts a new undo branch.
                $pdo->prepare('DELETE FROM page_composition_history WHERE page_id=? AND undone_at IS NOT NULL')->execute([$pageId]);
                $pdo->prepare('INSERT INTO page_composition_history (page_id,operation_id,user_id,before_json,after_json) VALUES (?,?,?,?,?)')
                    ->execute([$pageId, $this->uuid(), $userId, $before, $after]);
            },
        );
    }

    public function undo(int $pageId, int $userId, int $version): array
    {
        return $this->restoreOperation($pageId, $userId, $version, 'undo');
    }

    public function redo(int $pageId, int $userId, int $version): array
    {
        return $this->restoreOperation($pageId, $userId, $version, 'redo');
    }

    public function availability(int $pageId): array
    {
        if (!PageCompositionSchema::historyAvailable($this->pdo)) return ['can_undo' => false, 'can_redo' => false];
        $query = $this->pdo->prepare('SELECT undone_at FROM page_composition_history WHERE page_id=? ORDER BY id DESC');
        $query->execute([$pageId]);
        $states = $query->fetchAll(PDO::FETCH_COLUMN);
        return [
            'can_undo' => in_array(null, $states, true),
            'can_redo' => in_array(true, array_map(static fn ($value): bool => $value !== null, $states), true),
        ];
    }

    private function restoreOperation(int $pageId, int $userId, int $version, string $direction): array
    {
        if (!PageCompositionSchema::historyAvailable($this->pdo)) {
            return ['ok' => false, 'conflict' => false, 'code' => 409, 'message' => 'El historial de composición no está instalado.'];
        }
        $column = $direction === 'undo' ? 'before_json' : 'after_json';
        $order = $direction === 'undo' ? 'DESC' : 'ASC';
        $state = $direction === 'undo' ? 'undone_at IS NULL' : 'undone_at IS NOT NULL';

        return $this->revisions->mutateWorking(
            $pageId,
            $userId,
            $version,
            function (array &$draft) use ($pageId, $direction, $column, $order, $state): int {
                $query = $this->pdo->prepare("SELECT id,operation_id,{$column} AS state_json FROM page_composition_history WHERE page_id=? AND {$state} ORDER BY id {$order} LIMIT 1 FOR UPDATE");
                $query->execute([$pageId]);
                $row = $query->fetch(PDO::FETCH_ASSOC);
                if (!$row) throw new \DomainException($direction === 'undo' ? 'No hay cambios estructurales para deshacer.' : 'No hay cambios estructurales para rehacer.');
                $draft['sections'] = $this->composition->applyStructure($draft['sections'] ?? [], (string) $row['state_json']);
                return (int) $row['id'];
            },
            'manual',
            function (array $draft, mixed $id, int $nextVersion, PDO $pdo) use ($direction): void {
                $value = $direction === 'undo' ? date('Y-m-d H:i:s') : null;
                $update = $pdo->prepare('UPDATE page_composition_history SET undone_at=? WHERE id=? AND page_id=?');
                $update->execute([$value, (int) $id, (int) ($draft['page']['id'] ?? 0)]);
                if ($update->rowCount() !== 1) throw new \DomainException('El historial estructural cambió; vuelve a cargar el borrador.');
            },
        );
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
