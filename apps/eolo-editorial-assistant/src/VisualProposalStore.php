<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Crypto;
use App\Core\Database;
use DomainException;
use PDO;

final class VisualProposalStore
{
    public function __construct(private readonly ?PDO $pdo = null) {}

    public function createProposal(int $userId, array $proposal, int $usageId = 0): int
    {
        $statement = $this->connection()->prepare("INSERT INTO editorial_visual_records (user_id,usage_id,record_type,status,payload_cipher,sections_status,identity_status,expires_at) VALUES (?,?,'proposal','ready',?,'pending','pending',DATE_ADD(NOW(), INTERVAL 30 DAY))");
        $statement->execute([$userId, $usageId ?: null, $this->encrypt($proposal)]);
        return (int) $this->connection()->lastInsertId();
    }

    public function proposal(int $id, int $userId): ?array
    {
        $statement = $this->connection()->prepare("SELECT payload_cipher,sections_status,identity_status FROM editorial_visual_records WHERE id=? AND user_id=? AND record_type='proposal' AND status='ready' AND expires_at>NOW()");
        $statement->execute([$id, $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $payload = $this->decrypt((string) $row['payload_cipher']);
        $payload['_sections_status'] = (string) $row['sections_status'];
        $payload['_identity_status'] = (string) $row['identity_status'];
        return $payload;
    }

    public function claimProposalAction(int $id, int $userId, string $action): array
    {
        $column = $action === 'sections' ? 'sections_status' : ($action === 'identity' ? 'identity_status' : '');
        if ($column === '') throw new DomainException('La acción de propuesta no es válida.');
        $pdo = $this->connection();
        $pdo->beginTransaction();
        try {
            $claim = $pdo->prepare("UPDATE editorial_visual_records SET {$column}='applying' WHERE id=? AND user_id=? AND record_type='proposal' AND status='ready' AND {$column}='pending' AND expires_at>NOW()");
            $claim->execute([$id, $userId]);
            if ($claim->rowCount() !== 1) throw new DomainException('La propuesta no está disponible, ya se procesó o caducó.');
            $read = $pdo->prepare("SELECT payload_cipher FROM editorial_visual_records WHERE id=? AND user_id=? AND record_type='proposal'");
            $read->execute([$id, $userId]);
            $cipher = $read->fetchColumn();
            if (!is_string($cipher)) throw new DomainException('No se pudo recuperar la propuesta.');
            $payload = $this->decrypt($cipher);
            $pdo->commit();
            return $payload;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public function finishProposalAction(int $id, int $userId, string $action, bool $success): void
    {
        $column = $action === 'sections' ? 'sections_status' : ($action === 'identity' ? 'identity_status' : '');
        if ($column === '') throw new DomainException('La acción de propuesta no es válida.');
        $value = $success ? 'done' : 'pending';
        $this->connection()->prepare("UPDATE editorial_visual_records SET {$column}=? WHERE id=? AND user_id=? AND record_type='proposal' AND {$column}='applying'")
            ->execute([$value, $id, $userId]);
    }

    public function finishProposalActionInCurrentTransaction(int $id, int $userId, string $action): void
    {
        $column = $action === 'sections' ? 'sections_status' : ($action === 'identity' ? 'identity_status' : '');
        $pdo = $this->connection();
        if ($column === '' || !$pdo->inTransaction()) throw new DomainException('No se pudo confirmar la acción de propuesta.');
        $statement = $pdo->prepare("UPDATE editorial_visual_records SET {$column}='done' WHERE id=? AND user_id=? AND record_type='proposal' AND status='ready' AND {$column}='applying'");
        $statement->execute([$id, $userId]);
        if ($statement->rowCount() !== 1) throw new DomainException('La acción de propuesta cambió antes de guardarse.');
        $usage = $pdo->prepare("SELECT usage_id FROM editorial_visual_records WHERE id=? AND user_id=? AND record_type='proposal'");
        $usage->execute([$id, $userId]);
        $usageId = (int) $usage->fetchColumn();
        if ($usageId > 0) $pdo->prepare("UPDATE editorial_ai_usage SET status='accepted' WHERE id=? AND user_id=? AND task='visual' AND status='proposed'")->execute([$usageId, $userId]);
    }

    /** Inserted by the caller inside the page-batch transaction for atomic undo. */
    public function createBatchInCurrentTransaction(int $userId, array $payload): int
    {
        $pdo = $this->connection();
        if (!$pdo->inTransaction()) throw new DomainException('La instantánea de reversión requiere la transacción del lote.');
        $statement = $pdo->prepare("INSERT INTO editorial_visual_records (user_id,record_type,status,payload_cipher,sections_status,identity_status,expires_at) VALUES (?,'batch','applied',?,'done','done',DATE_ADD(NOW(), INTERVAL 30 DAY))");
        $statement->execute([$userId, $this->encrypt($payload)]);
        return (int) $pdo->lastInsertId();
    }

    public function claimBatchForRestore(int $id, int $userId): array
    {
        $pdo = $this->connection();
        $pdo->beginTransaction();
        try {
            $claim = $pdo->prepare("UPDATE editorial_visual_records SET status='restoring' WHERE id=? AND user_id=? AND record_type='batch' AND status='applied' AND expires_at>NOW()");
            $claim->execute([$id, $userId]);
            if ($claim->rowCount() !== 1) throw new DomainException('El lote ya se restauró, caducó o no pertenece a esta cuenta.');
            $read = $pdo->prepare("SELECT payload_cipher FROM editorial_visual_records WHERE id=? AND user_id=? AND record_type='batch'");
            $read->execute([$id, $userId]);
            $cipher = $read->fetchColumn();
            if (!is_string($cipher)) throw new DomainException('No se encontró la instantánea del lote.');
            $payload = $this->decrypt($cipher);
            $pdo->commit();
            return $payload;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public function finishBatchRestore(int $id, int $userId, bool $success): void
    {
        $status = $success ? 'restored' : 'applied';
        $this->connection()->prepare("UPDATE editorial_visual_records SET status=? WHERE id=? AND user_id=? AND record_type='batch' AND status='restoring'")
            ->execute([$status, $id, $userId]);
    }

    public function finishBatchRestoreInCurrentTransaction(int $id, int $userId): void
    {
        $pdo = $this->connection();
        if (!$pdo->inTransaction()) throw new DomainException('La restauración requiere la transacción del lote.');
        $statement = $pdo->prepare("UPDATE editorial_visual_records SET status='restored' WHERE id=? AND user_id=? AND record_type='batch' AND status='restoring'");
        $statement->execute([$id, $userId]);
        if ($statement->rowCount() !== 1) throw new DomainException('El punto de reversión cambió durante la restauración.');
    }

    public function batch(int $id, int $userId): ?array
    {
        return $this->readRecord($id, $userId, 'batch');
    }

    private function readRecord(int $id, int $userId, string $type): ?array
    {
        $statement = $this->connection()->prepare('SELECT payload_cipher FROM editorial_visual_records WHERE id=? AND user_id=? AND record_type=? AND status=? AND expires_at>NOW()');
        $statement->execute([$id, $userId, $type, $type === 'proposal' ? 'ready' : 'applied']);
        $cipher = $statement->fetchColumn();
        return is_string($cipher) ? $this->decrypt($cipher) : null;
    }

    private function encrypt(array $payload): string
    {
        return Crypto::encrypt(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function decrypt(string $cipher): array
    {
        $plain = Crypto::decrypt($cipher);
        $payload = is_string($plain) ? json_decode($plain, true) : null;
        if (!is_array($payload)) throw new DomainException('La propuesta cifrada no se pudo verificar.');
        return $payload;
    }

    private function connection(): PDO { return $this->pdo ?? Database::getInstance()->getPdo(); }
}
