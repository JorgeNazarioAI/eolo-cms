<?php
/**
 * Eolo Leads (CRM) — creación de tablas propias.
 *
 * Convención de migraciones de Apps: devolver un closure idempotente que recibe
 * el PDO compartido. AppManager::runMigrations() ejecuta cada archivo de este
 * directorio (ordenado) al INSTALAR la App. La limpieza al desinstalar se hace
 * en CRMApp::onUninstall() — el runner no la hace solo.
 *
 * NOTA ENUM: la columna `status` es un ENUM. Si en el futuro se añade un estado
 * al embudo, hace falta una migración `ALTER TABLE app_crm_leads MODIFY status
 * ENUM(...)`. Un UPDATE a un valor fuera del ENUM falla en silencio.
 */

return function (\PDO $pdo): void {
    // ── app_crm_leads ────────────────────────────────────────────────────
    $hasLeads = $pdo->query("SHOW TABLES LIKE 'app_crm_leads'")->fetch();
    if (!$hasLeads) {
        $pdo->exec("
            CREATE TABLE app_crm_leads (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
                submission_id INT NULL,
                form_id       INT NULL,
                title         VARCHAR(150) NOT NULL,
                client_name   VARCHAR(150) NULL,
                client_email  VARCHAR(150) NULL,
                client_phone  VARCHAR(50)  NULL,
                status        ENUM('new','contacted','in_progress','won','lost')
                                  NOT NULL DEFAULT 'new',
                position      INT NOT NULL DEFAULT 0,
                value         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                                  ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY ix_crm_status (status),
                KEY ix_crm_form (form_id),
                UNIQUE KEY uq_crm_submission (submission_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // FK opcional hacia las submissions de formularios. Se añade solo si la
        // tabla core existe, para no romper la instalación en entornos donde el
        // módulo de formularios no esté presente.
        $hasSubmissions = $pdo->query("SHOW TABLES LIKE 'custom_form_submissions'")->fetch();
        if ($hasSubmissions) {
            $pdo->exec("
                ALTER TABLE app_crm_leads
                ADD CONSTRAINT fk_crm_submission
                    FOREIGN KEY (submission_id)
                    REFERENCES custom_form_submissions(id)
                    ON DELETE SET NULL
            ");
        }
    }

    // ── app_crm_lead_notes ───────────────────────────────────────────────
    $hasNotes = $pdo->query("SHOW TABLES LIKE 'app_crm_lead_notes'")->fetch();
    if (!$hasNotes) {
        $pdo->exec("
            CREATE TABLE app_crm_lead_notes (
                id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
                lead_id    INT UNSIGNED NOT NULL,
                user_id    INT NULL,
                note       TEXT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY ix_crm_notes_lead (lead_id),
                CONSTRAINT fk_crm_note_lead
                    FOREIGN KEY (lead_id)
                    REFERENCES app_crm_leads(id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
};
