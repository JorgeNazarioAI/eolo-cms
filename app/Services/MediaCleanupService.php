<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\SectionMedia;
use App\Models\MediaModel;

/**
 * Orphan-media detection & purge for the permanent-delete flows.
 *
 * When a page, blog post or custom icon is permanently deleted, the media it
 * referenced may no longer be used anywhere. This service answers "is this
 * media still referenced?" across every place a media id can appear, and
 * purges (DB row + physical file) the ones that are truly orphaned.
 *
 * The media library and this service share MediaModel::usageIndex().
 *
 * Ordering contract: callers collect candidate ids BEFORE deleting the entity
 * (its content is gone afterwards), then delete the entity, THEN ask this
 * service which candidates are orphaned — so an entity never counts itself as
 * a live reference.
 */
class MediaCleanupService
{
    private Database $db;
    private MediaModel $media;

    public function __construct(?Database $db = null, ?MediaModel $media = null)
    {
        $this->db    = $db ?? Database::getInstance();
        $this->media = $media ?? new MediaModel();
    }

    // ─── Candidate collection (call BEFORE the entity is deleted) ─────────

    /**
     * Media ids referenced by a page's sections — including soft-deleted
     * sections, since a trashed section still pins its media.
     *
     * @return int[]
     */
    public function collectPageMediaIds(int $pageId): array
    {
        $this->db->query("SELECT content_json FROM sections WHERE page_id = :pid");
        $this->db->bind(':pid', $pageId);
        $rows = $this->db->resultSet() ?: [];

        $ids = [];
        foreach ($rows as $row) {
            foreach (SectionMedia::idsFrom($row->content_json ?? null) as $id) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Media ids referenced by a blog post: its featured image, the OG image
     * stored in seo_meta, and any /uploads/… image embedded in the HTML body.
     *
     * @return int[]
     */
    public function collectPostMediaIds(int $postId): array
    {
        $this->db->query("SELECT featured_image_id, content FROM blog_posts WHERE id = :id");
        $this->db->bind(':id', $postId);
        $post = $this->db->single();
        if (!$post) return [];

        $ids = [];
        if (!empty($post->featured_image_id)) {
            $ids[] = (int) $post->featured_image_id;
        }

        // OG image (a URL/path) → resolve to a media id.
        $this->db->query("SELECT og_image FROM seo_meta WHERE entity_type = 'post' AND entity_id = :id");
        $this->db->bind(':id', $postId);
        $seo = $this->db->single();
        if ($seo && !empty($seo->og_image)) {
            foreach ($this->resolveUrlsToMediaIds([$seo->og_image]) as $id) {
                $ids[] = $id;
            }
        }

        // Images embedded in the post HTML.
        foreach ($this->resolveUrlsToMediaIds($this->extractUploadUrls((string) ($post->content ?? ''))) as $id) {
            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }

    // ─── Orphan detection & purge (call AFTER the entity is deleted) ──────

    /**
     * Of the given candidate ids, purge (DB row + file) the ones no longer
     * referenced anywhere. Returns the count purged.
     */
    public function purgeOrphans(array $candidateIds): int
    {
        try {
            $files = $this->media->findByIds($candidateIds);
            $usage = $this->media->usageIndex($files);
            $orphans = array_keys(array_filter($usage, static fn (array $refs): bool => $refs === []));
            return $orphans && $this->media->purgePermanent($orphans) ? count($orphans) : 0;
        } catch (\Throwable $e) {
            app_log('[media] orphan check failed: ' . $e->getMessage());
            return 0;
        }
    }

    /** Pull every /uploads/… URL out of an HTML blob. */
    private function extractUploadUrls(string $html): array
    {
        if ($html === '' || !str_contains($html, '/uploads/')) return [];
        // Match src/href pointing at /uploads/… up to the closing quote.
        if (!preg_match_all('#/uploads/[^"\'\\s)]+#i', $html, $m)) return [];
        return array_values(array_unique($m[0]));
    }

    /**
     * Resolve a set of URLs/paths (absolute or web-relative) to media ids by
     * matching the tail against media.url / media.thumb_url.
     *
     * @param string[] $urls
     * @return int[]
     */
    private function resolveUrlsToMediaIds(array $urls): array
    {
        $ids = [];
        foreach ($urls as $raw) {
            $raw = (string) $raw;
            if ($raw === '') continue;
            // Normalise to the stored web-relative form (strip host if present).
            $path = $raw;
            if (str_starts_with($raw, 'http')) {
                $path = (string) (parse_url($raw, PHP_URL_PATH) ?? $raw);
            }
            $this->db->query(
                "SELECT id FROM media WHERE url = :p OR thumb_url = :p LIMIT 1"
            );
            $this->db->bind(':p', $path);
            $found = $this->db->single();
            if ($found) $ids[] = (int) $found->id;
        }
        return array_values(array_unique($ids));
    }
}
