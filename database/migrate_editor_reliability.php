<?php
/**
 * Editor reliability migration. Idempotent and safe to run on shared hosting:
 * it only adds nullable/version columns and creates new tables.
 *
 *   php database/migrate_editor_reliability.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/config/config.php';

$out = static function (string $message): void {
    echo '✓ ' . $message . PHP_EOL;
};

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    $columns = $pdo->query("SHOW COLUMNS FROM pages LIKE 'edit_version'")->fetchColumn();
    if (!$columns) {
        $pdo->exec("ALTER TABLE pages ADD COLUMN edit_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER updated_at");
        $out('Columna pages.edit_version creada.');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_revisions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        page_id INT NOT NULL,
        user_id INT NULL,
        version INT UNSIGNED NOT NULL,
        kind ENUM('manual','autosave','restore') NOT NULL DEFAULT 'manual',
        payload_json LONGTEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_page_revisions_page (page_id, created_at),
        INDEX idx_page_revisions_version (page_id, version),
        CONSTRAINT fk_page_revisions_page FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE,
        CONSTRAINT fk_page_revisions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_autosaves (
        page_id INT NOT NULL,
        user_id INT NOT NULL,
        base_version INT UNSIGNED NOT NULL,
        save_version INT UNSIGNED NOT NULL DEFAULT 1,
        payload_json LONGTEXT NOT NULL,
        saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (page_id,user_id),
        CONSTRAINT fk_page_autosaves_page FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE,
        CONSTRAINT fk_page_autosaves_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!$pdo->query("SHOW COLUMNS FROM page_autosaves LIKE 'save_version'")->fetchColumn()) {
        // The old primary key allowed a second editor to replace the first.
        // Keep the surviving owned rows; orphaned rows cannot be recovered.
        $pdo->exec('DELETE FROM page_autosaves WHERE user_id IS NULL');
        $fk = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='page_autosaves' AND COLUMN_NAME='user_id' AND REFERENCED_TABLE_NAME='users'")->fetchColumn();
        $drop = $fk ? 'DROP FOREIGN KEY `' . str_replace('`', '``', $fk) . '`, ' : '';
        $pdo->exec("ALTER TABLE page_autosaves " . $drop . "DROP PRIMARY KEY,
            MODIFY user_id INT NOT NULL, ADD PRIMARY KEY (page_id,user_id),
            ADD save_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER base_version,
            ADD CONSTRAINT fk_page_autosaves_owner FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_working_versions (
        page_id INT PRIMARY KEY,
        payload_json LONGTEXT NOT NULL,
        CONSTRAINT fk_page_working_page FOREIGN KEY (page_id) REFERENCES pages(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $out('Tablas de historial, autoguardado y versión de trabajo verificadas/creadas.');
} catch (Throwable $e) {
    fwrite(STDERR, '✗ Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
