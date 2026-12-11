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

namespace App\Models;

use App\Core\Database;

/**
 * Data access for the dynamic form builder.
 *
 * Single class fronts the three tables (forms / fields / submissions) since
 * they're tightly coupled — listing a form always requires its fields,
 * deleting a form cascades to both children via the FK.
 *
 * Privacy:
 *   - Raw IP is never stored; the controller passes a pre-hashed value.
 *   - data_json contains only what the visitor typed; no headers/cookies.
 *   - Retention purge is driven by per-form `retention_days`.
 */
class FormModel
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    // ─── Forms ────────────────────────────────────────────────────────────

    /** @return object[] */
    public function listForms(bool $includeDeleted = false): array
    {
        $where = $includeDeleted ? '' : 'WHERE deleted_at IS NULL';
        $this->db->query(
            "SELECT f.*,
                    (SELECT COUNT(*) FROM custom_form_fields ff WHERE ff.form_id = f.id) AS field_count,
                    (SELECT COUNT(*) FROM custom_form_submissions s WHERE s.form_id = f.id) AS submission_count,
                    (SELECT COUNT(*) FROM custom_form_submissions s WHERE s.form_id = f.id AND s.status = 'new') AS new_count
               FROM custom_forms f
              $where
              ORDER BY f.updated_at DESC"
        );
        return $this->db->resultSet() ?: [];
    }

    public function findById(int $id, bool $includeDeleted = false): ?object
    {
        $where = $includeDeleted ? '' : 'AND deleted_at IS NULL';
        $this->db->query("SELECT * FROM custom_forms WHERE id = :id $where LIMIT 1");
        $this->db->bind(':id', $id);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function findBySlug(string $slug): ?object
    {
        $this->db->query(
            "SELECT * FROM custom_forms WHERE slug = :slug AND deleted_at IS NULL AND is_enabled = 1 LIMIT 1"
        );
        $this->db->bind(':slug', $slug);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function createForm(array $data): int
    {
        $this->db->query(
            "INSERT INTO custom_forms
                (title, slug, description, recipients, success_message,
                 email_notify, is_enabled, retention_days, theme_json)
             VALUES
                (:title, :slug, :desc, :recipients, :success,
                 :notify, :enabled, :retention, :theme)"
        );
        $this->db->bind(':title',      (string) $data['title']);
        $this->db->bind(':slug',       (string) $data['slug']);
        $this->db->bind(':desc',       (string) ($data['description']     ?? ''));
        $this->db->bind(':recipients', (string) ($data['recipients']      ?? ''));
        $this->db->bind(':success',    (string) ($data['success_message'] ?? '¡Gracias! Hemos recibido tu mensaje.'));
        $this->db->bind(':notify',     (int)    !empty($data['email_notify']));
        $this->db->bind(':enabled',    (int)    ($data['is_enabled'] ?? 1));
        $this->db->bind(':retention',  (int)    ($data['retention_days'] ?? 365));
        $this->db->bind(':theme',      isset($data['theme_json']) ? (string) $data['theme_json'] : null);
        if (!$this->db->execute()) {
            throw new \RuntimeException('No se pudo crear el formulario.');
        }
        return (int) $this->db->lastInsertId();
    }

    public function updateForm(int $id, array $data): bool
    {
        $this->db->query(
            "UPDATE custom_forms
                SET title = :title,
                    slug = :slug,
                    description = :desc,
                    recipients = :recipients,
                    success_message = :success,
                    email_notify = :notify,
                    is_enabled = :enabled,
                    retention_days = :retention,
                    theme_json = :theme
              WHERE id = :id AND deleted_at IS NULL"
        );
        $this->db->bind(':id',         $id);
        $this->db->bind(':title',      (string) $data['title']);
        $this->db->bind(':slug',       (string) ($data['slug'] ?? ''));
        $this->db->bind(':desc',       (string) ($data['description']     ?? ''));
        $this->db->bind(':recipients', (string) ($data['recipients']      ?? ''));
        $this->db->bind(':success',    (string) ($data['success_message'] ?? ''));
        $this->db->bind(':notify',     (int)    !empty($data['email_notify']));
        $this->db->bind(':enabled',    (int)    ($data['is_enabled'] ?? 1));
        $this->db->bind(':retention',  (int)    ($data['retention_days'] ?? 365));
        $this->db->bind(':theme',      isset($data['theme_json']) ? (string) $data['theme_json'] : null);
        return (bool) $this->db->execute();
    }

    public function softDeleteForm(int $id): bool
    {
        $this->db->query("UPDATE custom_forms SET deleted_at = NOW() WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function restoreForm(int $id): bool
    {
        $this->db->query("UPDATE custom_forms SET deleted_at = NULL WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /** Hard-delete a soft-deleted form. CASCADE FKs drop fields + submissions. */
    public function permanentDeleteForm(int $id): bool
    {
        $this->db->query("DELETE FROM custom_forms WHERE id = :id AND deleted_at IS NOT NULL");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /** @return object[] Forms with deleted_at set, newest first. */
    public function listTrash(): array
    {
        $this->db->query(
            "SELECT f.*,
                    (SELECT COUNT(*) FROM custom_form_fields ff WHERE ff.form_id = f.id) AS field_count,
                    (SELECT COUNT(*) FROM custom_form_submissions s WHERE s.form_id = f.id) AS submission_count
               FROM custom_forms f
              WHERE deleted_at IS NOT NULL
              ORDER BY deleted_at DESC"
        );
        return $this->db->resultSet() ?: [];
    }

    /** Reuse the project slugify convention. Pads with -2, -3 on collision. */
    public function generateUniqueSlug(string $base, ?int $excludeId = null): string
    {
        $slug = self::slugify($base);
        if ($slug === '') $slug = 'formulario';
        $candidate = $slug;
        $n = 2;
        while (true) {
            $this->db->query("SELECT id FROM custom_forms WHERE slug = :s LIMIT 1");
            $this->db->bind(':s', $candidate);
            $hit = $this->db->single();
            if (!$hit || (int) $hit->id === (int) $excludeId) return $candidate;
            $candidate = $slug . '-' . $n++;
            if ($n > 1000) return $slug . '-' . time();
        }
    }

    private static function slugify(string $s): string
    {
        $s = trim($s);
        if (class_exists(\Transliterator::class)) {
            $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
            if ($t) $s = (string) $t->transliterate($s);
        } else {
            $s = mb_strtolower($s);
        }
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        return substr(trim($s, '-'), 0, 80);
    }

    // ─── Fields ───────────────────────────────────────────────────────────

    /** @return object[] */
    public function listFields(int $formId): array
    {
        $this->db->query(
            "SELECT * FROM custom_form_fields
              WHERE form_id = :fid
              ORDER BY sort_order ASC, id ASC"
        );
        $this->db->bind(':fid', $formId);
        return $this->db->resultSet() ?: [];
    }

    /**
     * Replace ALL fields of a form atomically. Used by the builder save —
     * the JS POSTs the full ordered list, we wipe + re-insert. Simpler than
     * diffing and avoids stale rows from removed fields.
     */
    public function replaceFields(int $formId, array $fields): void
    {
        $pdo = $this->db->getPdo();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            $del = $pdo->prepare("DELETE FROM custom_form_fields WHERE form_id = ?");
            $del->execute([$formId]);

            $ins = $pdo->prepare(
                "INSERT INTO custom_form_fields
                    (form_id, field_key, label, field_type, placeholder, help_text,
                     is_required, sort_order, options_json, validation_json)
                 VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($fields as $i => $f) {
                $ins->execute([
                    $formId,
                    (string) ($f['field_key'] ?? ('field_' . $i)),
                    (string) ($f['label'] ?? 'Sin etiqueta'),
                    (string) ($f['field_type'] ?? 'text'),
                    isset($f['placeholder']) ? (string) $f['placeholder'] : null,
                    isset($f['help_text'])   ? (string) $f['help_text']   : null,
                    (int) !empty($f['is_required']),
                    (int) ($f['sort_order'] ?? $i),
                    isset($f['options'])    ? (string) json_encode($f['options'])    : null,
                    isset($f['validation']) ? (string) json_encode($f['validation']) : null,
                ]);
            }
            if ($ownsTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if ($ownsTransaction) $pdo->rollBack();
            throw $e;
        }
    }

    // ─── Submissions ──────────────────────────────────────────────────────

    public function createSubmission(int $formId, array $data, string $ipHash, string $emailStatus = 'skipped', ?string $spamReason = null, ?string $submissionKey = null): int
    {
        $this->db->query(
            "INSERT INTO custom_form_submissions
                (form_id, data_json, ip_hash, submission_key, status, email_status, spam_reason)
             VALUES
                (:fid, :data, :iph, :key, :status, :em, :sp)"
        );
        $this->db->bind(':fid',    $formId);
        $this->db->bind(':data',   (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->db->bind(':iph',    $ipHash);
        $this->db->bind(':key',    $submissionKey);
        $this->db->bind(':status', $spamReason ? 'spam' : 'new');
        $this->db->bind(':em',     $emailStatus);
        $this->db->bind(':sp',     $spamReason);
        if (!$this->db->execute()) {
            throw new \RuntimeException('No se pudo guardar la respuesta.');
        }
        return (int) $this->db->lastInsertId();
    }

    public function findSubmissionByKey(int $formId, string $key): ?object
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $key)) return null;
        $this->db->query('SELECT * FROM custom_form_submissions WHERE form_id=:f AND submission_key=:k LIMIT 1');
        $this->db->bind(':f', $formId); $this->db->bind(':k', $key);
        $row = $this->db->single();
        return $row ?: null;
    }

    /**
     * Paginated submissions for an admin inbox.
     * Search filters by free text across data_json (LIKE).
     * Status filter narrows to one bucket.
     */
    public function listSubmissions(int $formId, int $offset = 0, int $limit = 25, string $status = '', string $search = ''): array
    {
        $sql = "SELECT * FROM custom_form_submissions WHERE form_id = :fid";
        if ($status !== '')  $sql .= " AND status = :st";
        if ($search !== '')  $sql .= " AND data_json LIKE :q";
        $sql .= " ORDER BY created_at DESC LIMIT $limit OFFSET $offset";

        $this->db->query($sql);
        $this->db->bind(':fid', $formId);
        if ($status !== '')  $this->db->bind(':st', $status);
        if ($search !== '')  $this->db->bind(':q',  '%' . $search . '%');
        return $this->db->resultSet() ?: [];
    }

    public function countSubmissions(int $formId, string $status = '', string $search = ''): int
    {
        $sql = "SELECT COUNT(*) AS n FROM custom_form_submissions WHERE form_id = :fid";
        if ($status !== '') $sql .= " AND status = :st";
        if ($search !== '') $sql .= " AND data_json LIKE :q";
        $this->db->query($sql);
        $this->db->bind(':fid', $formId);
        if ($status !== '') $this->db->bind(':st', $status);
        if ($search !== '') $this->db->bind(':q',  '%' . $search . '%');
        $row = $this->db->single();
        return (int) ($row->n ?? 0);
    }

    public function findSubmission(int $id): ?object
    {
        $this->db->query("SELECT * FROM custom_form_submissions WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        $r = $this->db->single();
        return $r ?: null;
    }

    public function setSubmissionStatus(int $id, string $status): bool
    {
        $this->db->query("UPDATE custom_form_submissions SET status = :st WHERE id = :id");
        $this->db->bind(':st', $status);
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    public function deleteSubmission(int $id): bool
    {
        $this->db->query("DELETE FROM custom_form_submissions WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool) $this->db->execute();
    }

    /**
     * Hard-delete submissions older than each form's retention_days. Returns
     * count purged. Idempotent: safe to run from cron.
     */
    public function purgeOldSubmissions(): int
    {
        $this->db->query(
            "DELETE s FROM custom_form_submissions s
              JOIN custom_forms f ON f.id = s.form_id
              WHERE f.retention_days > 0
                AND s.created_at < (NOW() - INTERVAL f.retention_days DAY)"
        );
        $this->db->execute();
        return $this->db->rowCount();
    }
}
