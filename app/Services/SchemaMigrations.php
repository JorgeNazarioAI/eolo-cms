<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class SchemaMigrations
{
    /** A per-database lock outlives the implicit commits issued by MySQL DDL. */
    public static function acquire(PDO $pdo): string
    {
        $database = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($database) || $database === '') {
            throw new RuntimeException('No hay una base seleccionada para migrar.');
        }
        $lock = 'eolo-schema:' . substr(hash('sha256', $database), 0, 48);
        $statement = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $statement->execute([$lock]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Otra instalación o migración está usando esta base.');
        }
        return $lock;
    }

    public static function release(PDO $pdo, string $lock): void
    {
        $pdo->prepare('DO RELEASE_LOCK(?)')->execute([$lock]);
    }

    /** Run SQL shipped by the installer or by an authenticated update. */
    public static function execute(PDO $pdo, string $sql): void
    {
        $statement = $pdo->query($sql);
        try {
            while ($statement->nextRowset()) {
                // Drain results so statement failures propagate to the caller.
            }
        } finally {
            $statement->closeCursor();
        }
    }

    /** Return true when applied and false when this exact SQL is already recorded. */
    public static function applyOnce(PDO $pdo, string $sql): bool
    {
        $lock = self::acquire($pdo);
        try {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations ('
                . 'id VARCHAR(64) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
            $id = hash('sha256', $sql);
            $applied = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE id = ?');
            $applied->execute([$id]);
            if ($applied->fetchColumn() !== false) {
                return false;
            }

            self::execute($pdo, $sql);
            $pdo->prepare('INSERT INTO schema_migrations (id, applied_at) VALUES (?, NOW())')->execute([$id]);
            return true;
        } finally {
            self::release($pdo, $lock);
        }
    }
}
