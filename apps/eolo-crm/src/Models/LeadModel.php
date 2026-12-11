<?php
namespace App\Apps\EoloCrm\Models;

use App\Core\Database;

/**
 * Capa de datos de app_crm_leads. Reusa el singleton Database del core (wrapper
 * PDO con prepared statements). Sin ORM.
 */
final class LeadModel
{
    public const TABLE = 'app_crm_leads';

    /** Estados válidos del embudo (deben coincidir con el ENUM de la columna). */
    public const STATUSES = ['new', 'contacted', 'in_progress', 'won', 'lost'];

    /**
     * Crea un lead desde un envío de formulario. Devuelve el id, o 0 si el
     * UNIQUE(submission_id) lo rechaza por duplicado (no es un error real).
     *
     * @param array{title:string,name:?string,email:?string,phone:?string} $parsed
     */
    public function createFromSubmission(int $submissionId, ?int $formId, array $parsed): int
    {
        $db = Database::getInstance();
        $db->query(
            'INSERT INTO ' . self::TABLE . '
                (submission_id, form_id, title, client_name, client_email, client_phone, status, position)
             VALUES (:sid, :fid, :title, :name, :email, :phone, :status,
                     (SELECT COALESCE(MAX(p.position), 0) + 1
                        FROM (SELECT position FROM ' . self::TABLE . ' WHERE status = :status2) AS p))'
        );
        $db->bind(':sid',     $submissionId);
        $db->bind(':fid',     $formId);
        $db->bind(':title',   $parsed['title'] ?? 'Nuevo lead');
        $db->bind(':name',    $parsed['name']  ?? null);
        $db->bind(':email',   $parsed['email'] ?? null);
        $db->bind(':phone',   $parsed['phone'] ?? null);
        $db->bind(':status',  'new');
        $db->bind(':status2', 'new');
        $db->execute();

        return (int) $db->lastInsertId();
    }

    /**
     * Inserta un lead manualmente o desde importación (sin submission asociada).
     * Posiciona al final de su columna de estado. Devuelve el id, o 0.
     *
     * @param array{title?:string,client_name?:?string,client_email?:?string,client_phone?:?string,status?:string,value?:float} $f
     */
    public function createManual(array $f): int
    {
        $status = in_array($f['status'] ?? 'new', self::STATUSES, true) ? $f['status'] : 'new';
        $title  = trim((string) ($f['title'] ?? ''));
        if ($title === '') {
            $title = 'Lead importado';
        }
        $db = Database::getInstance();
        $db->query(
            'INSERT INTO ' . self::TABLE . '
                (title, client_name, client_email, client_phone, status, value, position)
             VALUES (:title, :name, :email, :phone, :status, :value,
                     (SELECT COALESCE(MAX(p.position), 0) + 1
                        FROM (SELECT position FROM ' . self::TABLE . ' WHERE status = :status2) AS p))'
        );
        $db->bind(':title',  $title);
        $db->bind(':name',   $f['client_name']  ?? null);
        $db->bind(':email',  $f['client_email'] ?? null);
        $db->bind(':phone',  $f['client_phone'] ?? null);
        $db->bind(':status', $status);
        $db->bind(':value',  round((float) ($f['value'] ?? 0), 2));
        $db->bind(':status2', $status);
        return $db->execute() ? (int) $db->lastInsertId() : 0;
    }

    /** ¿Existe ya un lead con este email? (dedupe en importación). */
    public function existsByEmail(string $email): bool
    {
        $email = trim($email);
        if ($email === '') {
            return false;
        }
        $db = Database::getInstance();
        $db->query('SELECT 1 FROM ' . self::TABLE . ' WHERE client_email = :e LIMIT 1');
        $db->bind(':e', $email);
        return (bool) $db->single();
    }

    /** ¿Ya existe un lead para este envío? Respaldo al UNIQUE antes de insertar. */
    public function existsForSubmission(int $submissionId): bool
    {
        $db = Database::getInstance();
        $db->query('SELECT 1 FROM ' . self::TABLE . ' WHERE submission_id = :sid LIMIT 1');
        $db->bind(':sid', $submissionId);
        return (bool) $db->single();
    }

    /** Un lead por id, o null. */
    public function find(int $id): ?object
    {
        $db = Database::getInstance();
        $db->query('SELECT * FROM ' . self::TABLE . ' WHERE id = :id LIMIT 1');
        $db->bind(':id', $id);
        $row = $db->single();
        return $row ?: null;
    }

    /**
     * Todos los leads ordenados para el Kanban (por estado y posición).
     * Filtro opcional por formulario.
     * @return object[]
     */
    public function all(?int $formId = null): array
    {
        $db = Database::getInstance();
        $sql = 'SELECT * FROM ' . self::TABLE;
        if ($formId !== null) {
            $sql .= ' WHERE form_id = :fid';
        }
        $sql .= ' ORDER BY position ASC, created_at DESC';
        $db->query($sql);
        if ($formId !== null) {
            $db->bind(':fid', $formId);
        }
        return $db->resultSet() ?: [];
    }

    /**
     * Lista filtrable/ordenable para la vista de tabla (Fase 2).
     *
     * @param array{form_id?:?int,status?:?string,search?:?string,sort?:string,dir?:string} $opts
     * @return object[]
     */
    public function filter(array $opts = []): array
    {
        $db    = Database::getInstance();
        $conds = [];
        $binds = [];

        if (!empty($opts['form_id'])) {
            $conds[]        = 'form_id = :fid';
            $binds[':fid']  = (int) $opts['form_id'];
        }
        if (!empty($opts['status']) && in_array($opts['status'], self::STATUSES, true)) {
            $conds[]           = 'status = :st';
            $binds[':st']      = $opts['status'];
        }
        $search = trim((string) ($opts['search'] ?? ''));
        if ($search !== '') {
            $conds[]          = '(title LIKE :q OR client_name LIKE :q OR client_email LIKE :q OR client_phone LIKE :q)';
            $binds[':q']      = '%' . $search . '%';
        }

        // Whitelist de columnas de orden — nunca interpolar entrada cruda.
        $sortMap = [
            'created_at'   => 'created_at',
            'value'        => 'value',
            'status'       => 'status',
            'client_name'  => 'client_name',
            'title'        => 'title',
        ];
        $sortCol = $sortMap[$opts['sort'] ?? 'created_at'] ?? 'created_at';
        $dir     = strtolower((string) ($opts['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $sql = 'SELECT * FROM ' . self::TABLE;
        if ($conds) {
            $sql .= ' WHERE ' . implode(' AND ', $conds);
        }
        $sql .= " ORDER BY {$sortCol} {$dir}";

        $db->query($sql);
        foreach ($binds as $k => $v) {
            $db->bind($k, $v);
        }
        return $db->resultSet() ?: [];
    }

    /** Leads agrupados por estado, listos para pintar columnas. */
    public function grouped(?int $formId = null): array
    {
        $groups = array_fill_keys(self::STATUSES, []);
        foreach ($this->all($formId) as $lead) {
            $status = in_array($lead->status, self::STATUSES, true) ? $lead->status : 'new';
            $groups[$status][] = $lead;
        }
        return $groups;
    }

    /**
     * Mueve un lead a otro estado y reordena su columna destino, todo en una
     * transacción. $orderedIds es el orden final de tarjetas en esa columna.
     *
     * @param int[] $orderedIds
     */
    public function moveAndReorder(int $leadId, string $status, array $orderedIds): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }

        $db  = Database::getInstance();
        $pdo = $db->getPdo();
        $pdo->beginTransaction();
        try {
            // 1. Fija el estado de la tarjeta arrastrada.
            $db->query('UPDATE ' . self::TABLE . ' SET status = :status WHERE id = :id');
            $db->bind(':status', $status);
            $db->bind(':id', $leadId);
            $db->execute();

            // 2. Reescribe las posiciones de la columna destino según el orden recibido.
            $pos = 0;
            foreach ($orderedIds as $id) {
                $id = (int) $id;
                if ($id <= 0) {
                    continue;
                }
                $db->query('UPDATE ' . self::TABLE . ' SET position = :pos WHERE id = :id AND status = :status');
                $db->bind(':pos', $pos++);
                $db->bind(':id', $id);
                $db->bind(':status', $status);
                $db->execute();
            }

            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            app_log('[eolo-crm] moveAndReorder failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Métricas agregadas para el dashboard (Fase 1). Filtro opcional por
     * formulario. Devuelve conteos y valor por estado, totales, conversión,
     * tiempo medio de cierre y una serie temporal mensual.
     *
     * @return array<string,mixed>
     */
    public function stats(?int $formId = null): array
    {
        $db    = Database::getInstance();
        $where = $formId !== null ? ' WHERE form_id = :fid' : '';

        // Conteo + valor por estado.
        $db->query('SELECT status, COUNT(*) AS c, COALESCE(SUM(value),0) AS v FROM ' . self::TABLE . $where . ' GROUP BY status');
        if ($formId !== null) {
            $db->bind(':fid', $formId);
        }
        $rows     = $db->resultSet() ?: [];
        $byStatus = array_fill_keys(self::STATUSES, ['count' => 0, 'value' => 0.0]);
        foreach ($rows as $r) {
            if (isset($byStatus[$r->status])) {
                $byStatus[$r->status] = ['count' => (int) $r->c, 'value' => (float) $r->v];
            }
        }

        $total      = array_sum(array_column($byStatus, 'count'));
        $totalValue = array_sum(array_column($byStatus, 'value'));
        $won        = $byStatus['won']['count'];
        $lost       = $byStatus['lost']['count'];
        $closed     = $won + $lost;
        $conversion = $closed > 0 ? round($won / $closed * 100, 1) : 0.0;
        // Pipeline abierto = estados que aún no cierran.
        $openValue  = $byStatus['new']['value'] + $byStatus['contacted']['value'] + $byStatus['in_progress']['value'];

        // Tiempo medio de cierre (días) para leads ganados — usa updated_at como proxy.
        $db->query('SELECT AVG(DATEDIFF(updated_at, created_at)) AS d FROM ' . self::TABLE
            . ($formId !== null ? ' WHERE form_id = :fid AND' : ' WHERE') . " status = 'won'");
        if ($formId !== null) {
            $db->bind(':fid', $formId);
        }
        $avgRow  = $db->single();
        $avgDays = $avgRow && $avgRow->d !== null ? round((float) $avgRow->d, 1) : 0.0;

        // Serie temporal: leads por mes (últimos meses con datos, máx 6).
        $db->query('SELECT DATE_FORMAT(created_at, "%Y-%m") AS ym, COUNT(*) AS c FROM ' . self::TABLE . $where
            . ' GROUP BY ym ORDER BY ym DESC LIMIT 6');
        if ($formId !== null) {
            $db->bind(':fid', $formId);
        }
        $series = array_reverse($db->resultSet() ?: []);
        $timeline = [];
        foreach ($series as $s) {
            $timeline[] = ['label' => $s->ym, 'count' => (int) $s->c];
        }

        return [
            'by_status'   => $byStatus,
            'total'       => $total,
            'total_value' => round($totalValue, 2),
            'open_value'  => round($openValue, 2),
            'won_value'   => round($byStatus['won']['value'], 2),
            'won'         => $won,
            'lost'        => $lost,
            'conversion'  => $conversion,
            'avg_days'    => $avgDays,
            'timeline'    => $timeline,
        ];
    }

    /** Actualiza el valor estimado y/o datos de contacto de un lead. */
    public function updateDetails(int $id, array $fields): bool
    {
        $allowed = ['title', 'client_name', 'client_email', 'client_phone', 'value', 'status'];
        $set = [];
        $db  = Database::getInstance();

        $sets = [];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $fields)) {
                $sets[] = "$col = :$col";
                $set[$col] = $fields[$col];
            }
        }
        if (!$sets) {
            return false;
        }

        $db->query('UPDATE ' . self::TABLE . ' SET ' . implode(', ', $sets) . ' WHERE id = :id');
        foreach ($set as $col => $val) {
            $db->bind(":$col", $val);
        }
        $db->bind(':id', $id);
        return $db->execute();
    }
}
