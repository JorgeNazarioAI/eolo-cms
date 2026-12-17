<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Database;
use DomainException;
use PDO;

final class EditorialUsageLedger
{
    public function __construct(private readonly ?PDO $pdo = null) {}

    /** @return int reservation id */
    public function reserve(int $userId, EditorialTask $task, float $estimatedCostUsd = 0.0): int
    {
        $pdo = $this->connection();
        $lockName = 'eolo_editorial_ai_quota';
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 3)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) throw new DomainException('No se pudo reservar una solicitud. Espera y vuelve a intentarlo.');
        try {
            $user = $pdo->prepare('SELECT COUNT(*) FROM editorial_ai_usage WHERE user_id=? AND created_at>=CURRENT_DATE()');
            $user->execute([$userId]);
            $site = $pdo->query('SELECT COUNT(*), COALESCE(SUM(estimated_cost_usd),0) FROM editorial_ai_usage WHERE created_at>=DATE_FORMAT(CURRENT_DATE(), \'%Y-%m-01\')')->fetch(PDO::FETCH_NUM);
            if (!EditorialQuota::permits((int) $user->fetchColumn(), (int) ($site[0] ?? 0), (float) ($site[1] ?? 0) + max(0.0, $estimatedCostUsd))) {
                throw new DomainException('Se alcanzó la cuota editorial. La edición manual sigue disponible.');
            }
            $statement = $pdo->prepare('INSERT INTO editorial_ai_usage (user_id,task,target_type,target_id,context_json,provider,model,status,input_chars,output_chars,estimated_cost_usd) VALUES (?,?,?,?,?,?,?,\'pending\',?,?,?)');
            $targetId = $task->productId !== '' ? $task->productId : ($task->targetId ?: null);
            $context = [
                'field' => $task->field, 'fields' => $task->allowedFields(), 'section_id' => $task->sectionId,
                'section_type' => $task->sectionType, 'image_index' => $task->imageIndex,
                'version' => $task->version, 'draft_version' => $task->draftVersion,
            ];
            $statement->execute([$userId, $task->task, $task->target, $targetId, json_encode($context, JSON_THROW_ON_ERROR), 'mock', 'mock-editorial-v1', mb_strlen($task->source), 0, max(0.0, $estimatedCostUsd)]);
            return (int) $pdo->lastInsertId();
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    public function complete(int $id, int $userId, int $outputChars): void
    {
        $statement = $this->connection()->prepare("UPDATE editorial_ai_usage SET status='proposed',output_chars=? WHERE id=? AND user_id=? AND status='pending'");
        $statement->execute([max(0, min($outputChars, EditorialQuota::MAX_OUTPUT_CHARS)), $id, $userId]);
        if ($statement->rowCount() !== 1) throw new DomainException('La solicitud ya no está disponible.');
    }

    public function fail(int $id, int $userId): void
    {
        $this->connection()->prepare("UPDATE editorial_ai_usage SET status='failed' WHERE id=? AND user_id=? AND status='pending'")->execute([$id, $userId]);
    }

    public function assertPending(int $id, int $userId): array
    {
        $statement = $this->connection()->prepare('SELECT id,task,target_type,target_id,status FROM editorial_ai_usage WHERE id=? AND user_id=?');
        $statement->execute([$id, $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['status'] !== 'proposed') throw new DomainException('La propuesta no existe o ya se usó.');
        return $row;
    }

    /** Atomically claims a proposal so duplicate requests cannot apply it twice. */
    public function claimProposal(int $id, int $userId): array
    {
        $pdo = $this->connection();
        $statement = $pdo->prepare("UPDATE editorial_ai_usage SET status='applying' WHERE id=? AND user_id=? AND status='proposed'");
        $statement->execute([$id, $userId]);
        if ($statement->rowCount() !== 1) throw new DomainException('La propuesta no existe, ya se está guardando o ya se usó.');
        $read = $pdo->prepare('SELECT id,task,target_type,target_id,context_json,status FROM editorial_ai_usage WHERE id=? AND user_id=?');
        $read->execute([$id, $userId]);
        $row = $read->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('No se pudo verificar la propuesta.');
        return $row;
    }

    /** Release only when draft application failed before reporting success. */
    public function releaseClaim(int $id, int $userId): void
    {
        $this->connection()->prepare("UPDATE editorial_ai_usage SET status='proposed' WHERE id=? AND user_id=? AND status='applying'")->execute([$id, $userId]);
    }

    public function accepted(int $id, int $userId, ?string $targetId): void
    {
        $statement = $this->connection()->prepare("UPDATE editorial_ai_usage SET status='accepted',target_id=COALESCE(?,target_id) WHERE id=? AND user_id=? AND status='applying'");
        $statement->execute([$targetId, $id, $userId]);
        if ($statement->rowCount() !== 1) throw new DomainException('La propuesta ya fue aceptada o caducó.');
    }

    private function connection(): PDO
    {
        return $this->pdo ?? Database::getInstance()->getPdo();
    }
}
