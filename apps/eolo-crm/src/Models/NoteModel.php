<?php
namespace App\Apps\EoloCrm\Models;

use App\Core\Database;

/**
 * Capa de datos de app_crm_lead_notes — bitácora de seguimiento por lead.
 */
final class NoteModel
{
    public const TABLE = 'app_crm_lead_notes';

    /** Inserta una nota y devuelve su id. */
    public function add(int $leadId, ?int $userId, string $note): int
    {
        $db = Database::getInstance();
        $db->query(
            'INSERT INTO ' . self::TABLE . ' (lead_id, user_id, note)
             VALUES (:lead, :user, :note)'
        );
        $db->bind(':lead', $leadId);
        $db->bind(':user', $userId);
        $db->bind(':note', $note);
        $db->execute();
        return (int) $db->lastInsertId();
    }

    /**
     * Notas de un lead, más recientes primero, con el nombre del autor.
     * @return object[]
     */
    public function forLead(int $leadId): array
    {
        $db = Database::getInstance();
        $db->query(
            'SELECT n.id, n.note, n.created_at, n.user_id, u.name AS author_name
               FROM ' . self::TABLE . ' n
               LEFT JOIN users u ON u.id = n.user_id
              WHERE n.lead_id = :lead
              ORDER BY n.created_at DESC, n.id DESC'
        );
        $db->bind(':lead', $leadId);
        return $db->resultSet() ?: [];
    }
}
