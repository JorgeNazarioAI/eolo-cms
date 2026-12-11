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

namespace App\Controllers\Admin;

use App\Models\CustomIconModel;
use App\Models\MediaModel;

/**
 * Brand-uploaded icon library — admin CRUD + picker JSON endpoint.
 *
 * Routes (registered in index.php):
 *   GET    admin/icons/custom              UI: management page (full grid)
 *   GET    admin/icons/custom/list         JSON: list for the IconPicker (with ETag)
 *   POST   admin/icons/custom/upload       Multipart: file + label → 201
 *   POST   admin/icons/custom/update/:id   Edit label + use_current_color
 *   POST   admin/icons/custom/delete/:id   Soft-delete (409 if references > 0)
 *   GET    admin/icons/custom/refs/:id     JSON: where this icon is used
 *   POST   admin/icons/custom/replace/:id  Replace-and-delete in a transaction
 *
 * Auth: EDITOR+ via parent::__construct (mirrors IconController). VIEWER
 * cannot reach any of these endpoints.
 */
class CustomIconController extends BaseAdminController
{
    private CustomIconModel $icons;
    private MediaController $media;
    private MediaModel      $mediaModel;

    public function __construct()
    {
        parent::__construct();
        $this->requireRole('EDITOR');
        $this->icons      = new CustomIconModel();
        $this->media      = new MediaController();
        $this->mediaModel = new MediaModel();
    }

    // ─── UI: management page ─────────────────────────────────────────────

    /**
     * Back-compat redirect: the brand icon library moved into Identidad
     * Visual → Iconos de la marca. Old bookmarks (/admin/icons/custom)
     * forward to the new tab via ?tab=brand_icons.
     */
    public function index(): void
    {
        header('Location: ' . URLROOT . '/admin/branding?tab=brand_icons', true, 302);
        exit;
    }

    // ─── JSON: list for picker ───────────────────────────────────────────

    public function list(): void
    {
        $count = $this->icons->countActive();
        // Custom join via raw query — listActive() omits media.url. Single
        // SELECT, only active rows, ordered newest-first.
        $db = \App\Core\Database::getInstance();
        $db->query(
            "SELECT ci.id, ci.slug, ci.label, ci.mime, ci.use_current_color,
                    ci.width_px, ci.height_px, ci.updated_at, m.url AS preview_url
               FROM custom_icons ci
               JOIN media m ON m.id = ci.media_id
              WHERE ci.deleted_at IS NULL
              ORDER BY ci.created_at DESC
              LIMIT " . CustomIconModel::CAP_HARD
        );
        $rows = $db->resultSet() ?: [];

        // ETag based on max(updated_at) + count — cheap and stable.
        $maxUpdated = '';
        foreach ($rows as $r) {
            if (!empty($r->updated_at) && $r->updated_at > $maxUpdated) {
                $maxUpdated = (string) $r->updated_at;
            }
        }
        $etag = 'W/"' . sha1($maxUpdated . '|' . $count) . '"';

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, max-age=60');
        header("ETag: $etag");

        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return;
        }

        $items = array_map(function ($r) {
            return [
                'id'                => (int) $r->id,
                'slug'              => (string) $r->slug,
                'label'             => (string) $r->label,
                'mime'              => (string) $r->mime,
                'is_svg'            => $r->mime === 'image/svg+xml',
                'use_current_color' => (int) $r->use_current_color === 1,
                'width'             => $r->width_px  !== null ? (int) $r->width_px  : null,
                'height'            => $r->height_px !== null ? (int) $r->height_px : null,
                'preview_url'       => URLROOT . (string) $r->preview_url,
            ];
        }, $rows);

        echo json_encode([
            'count'    => $count,
            'cap_hard' => CustomIconModel::CAP_HARD,
            'cap_warn' => CustomIconModel::CAP_WARN,
            'items'    => $items,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // ─── Upload + create ─────────────────────────────────────────────────

    public function upload(): void
    {
        $this->requirePost();

        if (!isset($_FILES['file'])) {
            $this->respondError(400, 'missing_file', 'Falta el archivo.');
            return;
        }

        // Cap enforcement BEFORE we touch disk.
        $current = $this->icons->countActive();
        if ($current >= CustomIconModel::CAP_HARD) {
            $this->logIcon('WARN', 'cap exceeded', "current=$current max=" . CustomIconModel::CAP_HARD);
            $this->respondError(409, 'cap_exceeded',
                'Has alcanzado el máximo de ' . CustomIconModel::CAP_HARD . ' iconos. Elimina alguno antes de subir otro.');
            return;
        }

        $label = trim((string) ($_POST['label'] ?? ''));
        if ($label === '') {
            $label = pathinfo((string) ($_FILES['file']['name'] ?? 'icono'), PATHINFO_FILENAME);
        }
        if (mb_strlen($label) > 120) {
            $label = mb_substr($label, 0, 120);
        }
        $useCurrentColor = (string) ($_POST['use_current_color'] ?? '1') !== '0';

        // Hand off to MediaController::storeFile() with kind='icon' (D1).
        $result = $this->media->storeFile($_FILES['file'], 'icon', [
            'title'             => $label,
            'alt'               => $label,
            'use_current_color' => $useCurrentColor,
        ]);

        if (!$result->ok) {
            $this->logIcon('WARN', 'upload rejected',
                "reason={$result->errorCode} label=" . substr($label, 0, 40));
            $this->respondError(
                $result->errorCode === 'too_large' ? 413
                : ($result->errorCode === 'svg_rejected' ? 422 : 400),
                $result->errorCode,
                $result->errorMessage,
                $result->errorContext
            );
            return;
        }

        $slug = $this->icons->generateSlug($label);

        $iconId = $this->icons->create([
            'slug'              => $slug,
            'label'             => $label,
            'media_id'          => $result->mediaId,
            'mime'              => $result->mime,
            'sanitized_markup'  => $result->sanitizedMarkup,
            'width_px'          => $result->widthPx,
            'height_px'         => $result->heightPx,
            'use_current_color' => $useCurrentColor,
            'created_by'        => $this->currentUser->id ?? null,
        ]);

        $this->icons->regenerateManifest();

        $this->logIcon('INFO', 'upload ok',
            "slug=$slug mime={$result->mime} size={$result->sizeBytes}");

        if ($this->auditModel) {
            $this->auditModel->log(
                $this->currentUser->id ?? null, 'UPLOAD_CUSTOM_ICON', 'custom_icons', $iconId,
                ['slug' => $slug]
            );
        }

        $this->respondJson(201, [
            'id'    => $iconId,
            'slug'  => $slug,
            'label' => $label,
            'identifier' => 'custom:' . $slug,
        ]);
    }

    // ─── Edit metadata ───────────────────────────────────────────────────

    public function update(int $id): void
    {
        $this->requirePost();
        $icon = $this->icons->findById($id);
        if (!$icon || $icon->deleted_at !== null) {
            $this->respondError(404, 'not_found', 'Icono no encontrado.');
            return;
        }

        $label = trim((string) ($_POST['label'] ?? $icon->label));
        if ($label === '') $label = (string) $icon->label;
        if (mb_strlen($label) > 120) $label = mb_substr($label, 0, 120);

        $useCurrentColor = (string) ($_POST['use_current_color'] ?? '1') !== '0';

        $this->icons->updateMeta($id, $label, $useCurrentColor);
        $this->icons->regenerateManifest();

        $this->logIcon('INFO', 'update ok', "slug={$icon->slug} label=" . substr($label, 0, 40));

        $this->respondJson(200, [
            'id'                => $id,
            'label'             => $label,
            'use_current_color' => $useCurrentColor,
        ]);
    }

    // ─── Delete (with reference guard) ───────────────────────────────────

    public function delete(int $id): void
    {
        $this->requirePost();
        $icon = $this->icons->findById($id);
        if (!$icon || $icon->deleted_at !== null) {
            $this->respondError(404, 'not_found', 'Icono no encontrado.');
            return;
        }

        $refs = $this->icons->countReferences((string) $icon->slug);
        if ($refs['total'] > 0) {
            $this->logIcon('WARN', 'delete blocked',
                "slug={$icon->slug} pages={$refs['pages']} menus={$refs['menus']}");
            $this->respondError(409, 'has_references',
                "El icono está siendo usado en {$refs['total']} ubicación(es). Reemplázalo primero.",
                $refs);
            return;
        }

        $this->icons->softDelete($id);
        $this->icons->regenerateManifest();

        $this->logIcon('INFO', 'delete ok', "slug={$icon->slug}");

        if ($this->auditModel) {
            $this->auditModel->log(
                $this->currentUser->id ?? null, 'DELETE_CUSTOM_ICON', 'custom_icons', $id,
                ['slug' => $icon->slug]
            );
        }

        $this->respondJson(200, ['id' => $id, 'deleted' => true]);
    }

    // ─── References lookup ───────────────────────────────────────────────

    public function refs(int $id): void
    {
        $icon = $this->icons->findById($id);
        if (!$icon) {
            $this->respondError(404, 'not_found', 'Icono no encontrado.');
            return;
        }
        $refs = $this->icons->countReferences((string) $icon->slug);
        $this->respondJson(200, [
            'slug'  => $icon->slug,
            'pages' => $refs['pages'],
            'menus' => $refs['menus'],
            'total' => $refs['total'],
        ]);
    }

    // ─── Replace and delete (atomic) ─────────────────────────────────────

    /**
     * Replace every reference to this icon's slug with another icon's slug,
     * then soft-delete the original. Atomic — falls back via try/catch.
     *
     * POST body: replacement_slug=<slug-of-the-substitute>
     */
    public function replaceAndDelete(int $id): void
    {
        $this->requirePost();
        $icon = $this->icons->findById($id);
        if (!$icon || $icon->deleted_at !== null) {
            $this->respondError(404, 'not_found', 'Icono no encontrado.');
            return;
        }
        $replacementSlug = trim((string) ($_POST['replacement_slug'] ?? ''));
        if ($replacementSlug === '' || !preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $replacementSlug)) {
            $this->respondError(400, 'invalid_replacement', 'Slug de reemplazo inválido.');
            return;
        }
        if ($replacementSlug === $icon->slug) {
            $this->respondError(400, 'same_slug', 'El reemplazo es el mismo icono.');
            return;
        }
        $replacement = $this->icons->findActiveBySlug($replacementSlug);
        if (!$replacement) {
            $this->respondError(404, 'replacement_missing', 'El icono de reemplazo no existe o fue eliminado.');
            return;
        }

        $oldId = 'custom:' . $icon->slug;
        $newId = 'custom:' . $replacementSlug;

        // Run as a single transaction.
        $db = \App\Core\Database::getInstance();
        try {
            $pdo = $this->getPdoFromDb($db);
            $pdo->beginTransaction();

            // pages.content_json: blunt REPLACE works because the identifier
            // is JSON-string-quoted and the slug has no special chars.
            $pdo->prepare(
                "UPDATE pages SET content_json = REPLACE(content_json, :old, :new)
                   WHERE content_json LIKE :like"
            )->execute([
                ':old'  => json_encode($oldId),
                ':new'  => json_encode($newId),
                ':like' => '%' . str_replace(['_','%'], ['\\_','\\%'], json_encode($oldId)) . '%',
            ]);

            $pdo->prepare("UPDATE nav_menus SET icon = :new WHERE icon = :old AND deleted_at IS NULL")
                ->execute([':old' => $oldId, ':new' => $newId]);

            $pdo->prepare("UPDATE custom_icons SET deleted_at = NOW() WHERE id = :id AND deleted_at IS NULL")
                ->execute([':id' => $id]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->logIcon('ERROR', 'replace failed', "slug={$icon->slug} err=" . $e->getMessage());
            $this->respondError(500, 'tx_failed', 'No se pudo completar el reemplazo.');
            return;
        }

        $this->icons->regenerateManifest();
        $this->logIcon('INFO', 'replace ok', "old={$icon->slug} new=$replacementSlug");

        $this->respondJson(200, [
            'id'                => $id,
            'replaced_with'     => $replacementSlug,
            'deleted'           => true,
        ]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function respondJson(int $status, array $body): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function respondError(int $status, string $code, string $message, array $context = []): void
    {
        $this->respondJson($status, [
            'error'   => $code,
            'message' => $message,
            'context' => $context,
        ]);
    }

    /** Reach the raw PDO from the Database wrapper for transaction control. */
    private function getPdoFromDb(\App\Core\Database $db): \PDO
    {
        // Database::$dbh is private; expose via reflection. Cached statically.
        static $ref;
        if (!$ref) {
            $ref = new \ReflectionProperty(\App\Core\Database::class, 'dbh');
            $ref->setAccessible(true);
        }
        return $ref->getValue($db);
    }

    private function logIcon(string $level, string $event, string $detail = ''): void
    {
        $line = "[iconography] $level $event" . ($detail !== '' ? " $detail" : '');
        error_log($line);
    }
}
