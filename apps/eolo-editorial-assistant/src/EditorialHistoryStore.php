<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Crypto;
use App\Core\Database;
use PDO;

final class EditorialHistoryStore
{
    public function __construct(private readonly ?PDO $pdo = null) {}

    public function record(int $userId, string $target, string $targetId, string $field, array $before, array $after, int $version, int $targetSubId = 0, string $sectionType = ''): int
    {
        $this->connection()->exec('DELETE FROM editorial_ai_history WHERE expires_at<=NOW()');
        $statement = $this->connection()->prepare('INSERT INTO editorial_ai_history (user_id,target_type,target_id,target_sub_id,section_type,field_name,before_cipher,after_cipher,applied_version,expires_at) VALUES (?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(), INTERVAL 30 DAY))');
        $statement->execute([$userId, $target, $targetId, $targetSubId ?: null, $sectionType, $field, Crypto::encrypt(json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), Crypto::encrypt(json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), $version]);
        return (int) $this->connection()->lastInsertId();
    }

    public function find(int $id, int $userId): ?array
    {
        $statement = $this->connection()->prepare('SELECT id,target_type,target_id,target_sub_id,section_type,field_name,before_cipher,after_cipher,applied_version FROM editorial_ai_history WHERE id=? AND user_id=? AND expires_at>NOW()');
        $statement->execute([$id, $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $before = Crypto::decrypt((string) $row['before_cipher']);
        $after = Crypto::decrypt((string) $row['after_cipher']);
        $row['before'] = is_string($before) ? json_decode($before, true) : null;
        $row['after'] = is_string($after) ? json_decode($after, true) : null;
        if (!is_array($row['before']) || !is_array($row['after'])) return null;
        return $row;
    }

    private function connection(): PDO
    {
        return $this->pdo ?? Database::getInstance()->getPdo();
    }
}
