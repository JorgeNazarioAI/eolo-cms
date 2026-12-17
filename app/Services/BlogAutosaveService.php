<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\HtmlSanitizer;
use PDO;

final class BlogAutosaveService
{
    private const STRING_LIMITS = [
        'title' => 255, 'slug' => 255, 'excerpt' => 1000, 'tags' => 1200, 'published_at' => 32,
        'status' => 20, 'featured_image_id' => 10, 'show_author' => 5, 'allow_comments' => 5,
        'seo_meta_title' => 255, 'seo_meta_description' => 1000, 'seo_meta_focus_keyword' => 255,
        'seo_meta_canonical' => 2048, 'seo_meta_og_title' => 255, 'seo_meta_og_description' => 1000,
        'seo_meta_og_image' => 2048, 'seo_meta_schema' => 20000, 'seo_meta_noindex' => 5, 'seo_meta_nofollow' => 5,
        'seo_meta_sitemap_exclude' => 5,
    ];
    public const MAX_CONTENT_BYTES = 524288;

    public function __construct(private PDO $pdo)
    {
    }

    public static function payload(array $input): array
    {
        $value = [];
        foreach (self::STRING_LIMITS as $key => $limit) {
            $value[$key] = is_string($input[$key] ?? null) ? mb_substr($input[$key], 0, $limit) : '';
        }
        $html = is_string($input['content'] ?? null) ? $input['content'] : '';
        if (strlen($html) > self::MAX_CONTENT_BYTES) {
            throw new \LengthException('El artículo supera el límite de autoguardado.');
        }
        $value['content'] = HtmlSanitizer::clean($html);
        $value['categories'] = [];
        foreach (array_slice((array) ($input['categories'] ?? []), 0, 100) as $id) {
            if ((is_string($id) || is_int($id)) && ctype_digit((string) $id) && (int) $id > 0) {
                $value['categories'][] = (int) $id;
            }
        }
        return $value;
    }

    public function read(int $postId, int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT base_version, save_version, payload_json FROM blog_autosaves WHERE user_id=? AND post_key=?'
        );
        $statement->execute([$userId, $postId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ? [
            'base_version' => (int) $row['base_version'],
            'save_version' => (int) $row['save_version'],
            'payload' => json_decode((string) $row['payload_json'], true, 8, JSON_THROW_ON_ERROR),
        ] : ['base_version' => 0, 'save_version' => 0, 'payload' => []];
    }

    /** Store a draft independently of the published post. Zero represents a new article. */
    public function save(int $postId, int $userId, int $baseVersion, int $expected, array $input): array
    {
        $payload = self::payload($input);
        $json = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $this->pdo->beginTransaction();
        try {
            if ($postId === 0) {
                $lock = $this->pdo->prepare("SELECT id FROM users WHERE id=? AND status='ACTIVE' FOR UPDATE");
                $lock->execute([$userId]);
                $version = $lock->fetchColumn() === false ? null : 0;
            } else {
                $lock = $this->pdo->prepare('SELECT edit_version FROM blog_posts WHERE id=? AND deleted_at IS NULL FOR UPDATE');
                $lock->execute([$postId]);
                $current = $lock->fetchColumn();
                $version = $current === false ? null : (int) $current;
            }

            $draft = $this->read($postId, $userId);
            if ($version !== $baseVersion || $draft['save_version'] !== $expected) {
                $this->pdo->rollBack();
                return ['ok' => false, 'conflict' => true, 'edit_version' => $version, 'save_version' => $draft['save_version']];
            }

            $next = $expected + 1;
            $statement = $this->pdo->prepare(
                'INSERT INTO blog_autosaves (user_id, post_key, post_id, base_version, save_version, payload_json)
                 VALUES (?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE base_version=VALUES(base_version),save_version=VALUES(save_version),
                     payload_json=VALUES(payload_json),saved_at=CURRENT_TIMESTAMP'
            );
            $statement->execute([$userId, $postId, $postId ?: null, $baseVersion, $next, $json]);
            $this->pdo->commit();
            return ['ok' => true, 'save_version' => $next];
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Call from the manual save transaction. This changes the live version only upon commit. */
    public function claimPostVersion(int $postId, int $version): bool
    {
        $statement = $this->pdo->prepare('UPDATE blog_posts SET edit_version=edit_version+1 WHERE id=? AND edit_version=? AND deleted_at IS NULL');
        $statement->execute([$postId, $version]);
        return $statement->rowCount() === 1;
    }

    public function clear(int $postId, int $userId, int $saveVersion): void
    {
        $this->pdo->prepare("UPDATE blog_autosaves SET payload_json='{}' WHERE user_id=? AND post_key=? AND save_version=?")
            ->execute([$userId, $postId, $saveVersion]);
    }
}
