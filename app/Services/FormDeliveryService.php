<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\MailService;

/** Bounded, idempotent notification delivery for saved form submissions. */
final class FormDeliveryService
{
    private Database $db;
    public function __construct(?Database $db = null, private ?MailService $mail = null)
    {
        $this->db = $db ?: Database::getInstance();
    }

    public function deliver(int $submissionId): bool
    {
        $pdo = $this->db->getPdo();
        $stmt = $pdo->prepare(
            'SELECT s.form_id, s.data_json, s.email_status, s.email_delivered_to,
                    f.title AS form_title, f.recipients, f.email_notify
             FROM custom_form_submissions s JOIN custom_forms f ON f.id=s.form_id
             WHERE s.id=? LIMIT 1'
        );
        $stmt->execute([$submissionId]); $sub = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$sub || empty($sub['email_notify']) || $sub['email_status'] === 'sent') return false;
        $claim = $pdo->prepare("UPDATE custom_form_submissions SET email_status='sending', email_attempts=email_attempts+1, email_last_attempt_at=NOW() WHERE id=? AND email_status IN ('pending','failed') AND email_attempts < 5 AND (email_next_attempt_at IS NULL OR email_next_attempt_at <= NOW())");
        $claim->execute([$submissionId]);
        if ($claim->rowCount() !== 1) return false;
        $data = json_decode((string) $sub['data_json'], true) ?: [];
        $fields = $pdo->prepare('SELECT label,field_key FROM custom_form_fields WHERE form_id=? ORDER BY sort_order,id');
        $fields->execute([(int) $sub['form_id']]);
        $body = '<p>Has recibido una respuesta al formulario <strong>' . htmlspecialchars((string) $sub['form_title'], ENT_QUOTES) . '</strong>.</p><hr>';
        foreach ($fields->fetchAll(\PDO::FETCH_ASSOC) as $field) {
            $value = $data[$field['field_key']] ?? ''; if (is_array($value)) $value = implode(', ', array_map('strval', $value));
            $body .= '<p><strong>' . htmlspecialchars((string) $field['label'], ENT_QUOTES) . ':</strong> ' . nl2br(htmlspecialchars((string) $value, ENT_QUOTES)) . '</p>';
        }
        $recipients = array_filter(array_map('trim', explode(',', (string) $sub['recipients'])), static fn(string $to): bool => (bool) filter_var($to, FILTER_VALIDATE_EMAIL));
        // Read progress after claiming the row: a previous attempt may have
        // completed while this worker waited for the claim.
        $progress = $pdo->prepare('SELECT email_delivered_to FROM custom_form_submissions WHERE id=?');
        $progress->execute([$submissionId]);
        $delivered = array_fill_keys(json_decode((string) $progress->fetchColumn(), true) ?: [], true);
        $saveProgress = $pdo->prepare("UPDATE custom_form_submissions SET email_delivered_to=? WHERE id=? AND email_status='sending'");
        $error = $recipients ? null : 'No hay destinatarios válidos configurados.';
        $subject = str_replace(["\r", "\n"], ' ', (string) $sub['form_title']);
        $attempted = [];
        foreach ($recipients as $to) {
            $key = hash('sha256', strtolower($to));
            if (isset($delivered[$key]) || isset($attempted[$key])) continue;
            $attempted[$key] = true;
            $this->mail ??= new MailService();
            if (!$this->mail->send($to, 'Nuevo envío de "' . $subject . '"', $body)) {
                $error = 'El transporte de correo rechazó al menos un envío. Consulta el registro de correo.';
                continue;
            }
            $delivered[$key] = true;
            // If the receipt cannot be stored, the row remains "sending".
            // Automatically retrying after an unknown outcome can duplicate mail.
            $saveProgress->execute([json_encode(array_keys($delivered), JSON_THROW_ON_ERROR), $submissionId]);
        }
        $ok = $error === null;
        $finish = $pdo->prepare("UPDATE custom_form_submissions SET email_status=?, email_error=?, email_next_attempt_at=? WHERE id=? AND email_status='sending'");
        $finish->execute([$ok ? 'sent' : 'failed', $error, $ok ? null : date('Y-m-d H:i:s', time() + 300), $submissionId]);
        return $ok;
    }

    /** Process due notifications from a cron job, still bounded per row. */
    public function deliverPending(int $limit = 20): int
    {
        $stmt = $this->db->getPdo()->prepare("SELECT id FROM custom_form_submissions WHERE email_status IN ('pending','failed') AND email_attempts < 5 AND (email_next_attempt_at IS NULL OR email_next_attempt_at <= NOW()) ORDER BY created_at ASC LIMIT " . max(1, min(100, $limit)));
        $stmt->execute();
        $sent = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            try {
                if ($this->deliver((int) $id)) $sent++;
            } catch (\Throwable $e) {
                app_log('[forms] delivery could not be confirmed: ' . $e->getMessage(), ['submission_id' => (int) $id]);
            }
        }
        return $sent;
    }
}
