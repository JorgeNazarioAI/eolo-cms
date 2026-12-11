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
namespace App\Models;

use App\Core\Database;

/**
 * Keyword registry (seo_keywords). A planning aid: which keyword targets which
 * URL, its intent/priority and manually tracked position. No live SERP data —
 * positions are entered by hand (live tracking needs a paid API and is out of
 * scope by design).
 */
class SeoKeywordModel
{
    public const INTENTS    = ['informativa', 'comercial', 'transaccional', 'local', 'marca'];
    public const PRIORITIES = ['alta', 'media', 'baja'];

    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?: Database::getInstance();
    }

    /** @return array<int,object> */
    public function getAll(): array
    {
        $this->db->query(
            "SELECT * FROM seo_keywords
             ORDER BY FIELD(priority,'alta','media','baja'), keyword ASC"
        );
        return $this->db->resultSet() ?: [];
    }

    public function findById(int $id): ?object
    {
        $this->db->query("SELECT * FROM seo_keywords WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }

    /** @param array<string,mixed> $d already-sanitized fields */
    public function save(array $d, ?int $id = null): bool
    {
        if ($id) {
            $sql = "UPDATE seo_keywords SET keyword=:k, target_url=:u, intent=:i, priority=:p,
                        volume=:v, difficulty=:df, current_pos=:cp, target_pos=:tp,
                        review_date=:rd, notes=:n WHERE id=:id";
        } else {
            $sql = "INSERT INTO seo_keywords (keyword,target_url,intent,priority,volume,
                        difficulty,current_pos,target_pos,review_date,notes)
                    VALUES (:k,:u,:i,:p,:v,:df,:cp,:tp,:rd,:n)";
        }
        $this->db->query($sql);
        $this->db->bind(':k',  $d['keyword']);
        $this->db->bind(':u',  $d['target_url']);
        $this->db->bind(':i',  $d['intent']);
        $this->db->bind(':p',  $d['priority']);
        $this->db->bind(':v',  $d['volume']);
        $this->db->bind(':df', $d['difficulty']);
        $this->db->bind(':cp', $d['current_pos']);
        $this->db->bind(':tp', $d['target_pos']);
        $this->db->bind(':rd', $d['review_date']);
        $this->db->bind(':n',  $d['notes']);
        if ($id) $this->db->bind(':id', $id);
        return $this->db->execute();
    }

    public function delete(int $id): void
    {
        $this->db->query("DELETE FROM seo_keywords WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->execute();
    }

    /**
     * Sanitize raw POST into the storable shape. Empty optionals become null.
     *
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    public static function fromPost(array $post): array
    {
        $int = static function ($v): ?int {
            $v = trim((string) $v);
            return $v === '' || !is_numeric($v) ? null : (int) $v;
        };
        $intent = in_array($post['intent'] ?? '', self::INTENTS, true) ? (string) $post['intent'] : null;
        $prio   = in_array($post['priority'] ?? '', self::PRIORITIES, true) ? (string) $post['priority'] : 'media';
        $date   = trim((string) ($post['review_date'] ?? ''));
        return [
            'keyword'     => mb_substr(trim((string) ($post['keyword'] ?? '')), 0, 160),
            'target_url'  => mb_substr(trim((string) ($post['target_url'] ?? '')), 0, 255) ?: null,
            'intent'      => $intent,
            'priority'    => $prio,
            'volume'      => $int($post['volume'] ?? ''),
            'difficulty'  => $int($post['difficulty'] ?? ''),
            'current_pos' => $int($post['current_pos'] ?? ''),
            'target_pos'  => $int($post['target_pos'] ?? ''),
            'review_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
            'notes'       => mb_substr(trim((string) ($post['notes'] ?? '')), 0, 1000) ?: null,
        ];
    }

    /**
     * Detect keyword cannibalization: focus keywords shared by more than one
     * piece of content (from seo_meta.focus_keyword). Returns groups keyed by
     * the normalized keyword.
     *
     * @return array<int,array{keyword:string,count:int,entities:array<int,object>}>
     */
    public function cannibalization(): array
    {
        $this->db->query(
            "SELECT LOWER(TRIM(focus_keyword)) AS kw, entity_type, entity_id
               FROM seo_meta
              WHERE focus_keyword IS NOT NULL AND TRIM(focus_keyword) <> ''"
        );
        $rows = $this->db->resultSet() ?: [];
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r->kw][] = $r;
        }
        $out = [];
        foreach ($groups as $kw => $entities) {
            if (count($entities) > 1) {
                $out[] = ['keyword' => $kw, 'count' => count($entities), 'entities' => $entities];
            }
        }
        return $out;
    }
}
