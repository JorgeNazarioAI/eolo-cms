<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Database;
use DomainException;
use PDO;

final class VisualProposalQuota
{
    public function __construct(private readonly ?PDO $pdo = null) {}

    public function reserve(int $userId, int $inputChars, int $pageCount, string $requestNonce): int
    {
        if ($inputChars < 1 || $inputChars > EditorialQuota::MAX_SOURCE_CHARS) {
            throw new DomainException('El encargo supera el tamaño máximo permitido.');
        }
        if (!preg_match('/\A[a-f0-9]{32}\z/', $requestNonce)) throw new DomainException('El identificador de solicitud no es válido.');
        $pdo = $this->connection();
        $lockName = 'eolo_editorial_ai_quota';
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 3)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) throw new DomainException('No se pudo reservar una solicitud. Espera y vuelve a intentarlo.');
        try {
            $user = $pdo->prepare('SELECT COUNT(*) FROM editorial_ai_usage WHERE user_id=? AND created_at>=CURRENT_DATE()');
            $user->execute([$userId]);
            $site = $pdo->query("SELECT COUNT(*), COALESCE(SUM(estimated_cost_usd),0) FROM editorial_ai_usage WHERE created_at>=DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01')")->fetch(PDO::FETCH_NUM);
            if (!EditorialQuota::permits((int) $user->fetchColumn(), (int) ($site[0] ?? 0), (float) ($site[1] ?? 0))) {
                throw new DomainException('Se alcanzó la cuota. La edición manual sigue disponible.');
            }
            $statement = $pdo->prepare("INSERT INTO editorial_ai_usage (user_id,task,target_type,target_id,context_json,provider,model,status,input_chars,output_chars,estimated_cost_usd) VALUES (?,'visual','visual',NULL,?,'mock','mock-visual-v1','pending',?,0,0)");
            $statement->execute([$userId, json_encode(['page_count' => max(1, min(3, $pageCount)), 'nonce' => $requestNonce], JSON_THROW_ON_ERROR), $inputChars]);
            return (int) $pdo->lastInsertId();
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    public function complete(int $id, int $userId, int $outputChars): void
    {
        if ($outputChars < 0 || $outputChars > EditorialQuota::MAX_OUTPUT_CHARS) {
            throw new DomainException('La propuesta supera el tamaño máximo permitido.');
        }
        $statement = $this->connection()->prepare("UPDATE editorial_ai_usage SET status='proposed',output_chars=? WHERE id=? AND user_id=? AND task='visual' AND status='pending'");
        $statement->execute([$outputChars, $id, $userId]);
        if ($statement->rowCount() !== 1) throw new DomainException('La solicitud ya no está disponible.');
    }

    public function fail(int $id, int $userId): void
    {
        $this->connection()->prepare("UPDATE editorial_ai_usage SET status='failed' WHERE id=? AND user_id=? AND task='visual' AND status='pending'")->execute([$id, $userId]);
    }

    public function assertPending(int $id, int $userId): void
    {
        $statement = $this->connection()->prepare("SELECT status FROM editorial_ai_usage WHERE id=? AND user_id=? AND task='visual' FOR UPDATE");
        $statement->execute([$id, $userId]);
        if ($statement->fetchColumn() !== 'pending') throw new DomainException('La generación fue cancelada o ya no está disponible.');
    }

    public function cancelByNonce(int $userId, string $requestNonce): bool
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $requestNonce)) return false;
        $pdo = $this->connection();
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare("SELECT id,status FROM editorial_ai_usage WHERE user_id=? AND task='visual' AND context_json LIKE ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $statement->execute([$userId, '%"nonce":"' . $requestNonce . '"%']);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['status'] !== 'pending') {
                $pdo->rollBack();
                if (($row['status'] ?? null) !== 'proposed') return false;

                // Match proposal actions' lock order (proposal row, then usage row).
                $pdo->beginTransaction();
                $proposal = $pdo->prepare("SELECT id,sections_status,identity_status FROM editorial_visual_records WHERE usage_id=? AND user_id=? AND record_type='proposal' AND status='ready' FOR UPDATE");
                $proposal->execute([(int) $row['id'], $userId]);
                $record = $proposal->fetch(PDO::FETCH_ASSOC);
                if (!$record || $record['sections_status'] !== 'pending' || $record['identity_status'] !== 'pending') {
                    $pdo->rollBack();
                    return false;
                }
                $update = $pdo->prepare("UPDATE editorial_ai_usage SET status='cancelled' WHERE id=? AND user_id=? AND task='visual' AND status='proposed'");
                $update->execute([(int) $row['id'], $userId]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    return false;
                }
                $delete = $pdo->prepare("DELETE FROM editorial_visual_records WHERE id=? AND user_id=? AND record_type='proposal' AND status='ready' AND sections_status='pending' AND identity_status='pending'");
                $delete->execute([(int) $record['id'], $userId]);
                if ($delete->rowCount() !== 1) throw new DomainException('La propuesta cambió antes de confirmar la cancelación.');
                $pdo->commit();
                return true;
            }
            $update = $pdo->prepare("UPDATE editorial_ai_usage SET status='cancelled' WHERE id=? AND user_id=? AND task='visual' AND status='pending'");
            $update->execute([(int) $row['id'], $userId]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return false;
            }
            $pdo->commit();
            return true;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private function connection(): PDO { return $this->pdo ?? Database::getInstance()->getPdo(); }
}
