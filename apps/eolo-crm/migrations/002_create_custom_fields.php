<?php
/**
 * Eolo Leads (CRM) — campos personalizados (Fase 3).
 *
 *   • app_crm_custom_fields — definición de campos extra (label, tipo, opciones)
 *   • app_crm_lead_values   — valor de cada campo por lead (clave-valor)
 *
 * Modelo clave-valor: añadir campos no altera la tabla de leads. Idempotente.
 * La limpieza al desinstalar se amplía en CRMApp::onUninstall().
 */

return function (\PDO $pdo): void {
    $hasFields = $pdo->query("SHOW TABLES LIKE 'app_crm_custom_fields'")->fetch();
    if (!$hasFields) {
        $pdo->exec("
            CREATE TABLE app_crm_custom_fields (
                id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
                slug       VARCHAR(64)  NOT NULL,
                label      VARCHAR(150) NOT NULL,
                type       ENUM('text','textarea','number','date','select','checkbox')
                               NOT NULL DEFAULT 'text',
                options    TEXT NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_crm_field_slug (slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $hasValues = $pdo->query("SHOW TABLES LIKE 'app_crm_lead_values'")->fetch();
    if (!$hasValues) {
        $pdo->exec("
            CREATE TABLE app_crm_lead_values (
                id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
                lead_id  INT UNSIGNED NOT NULL,
                field_id INT UNSIGNED NOT NULL,
                value    TEXT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_crm_lead_field (lead_id, field_id),
                KEY ix_crm_values_lead (lead_id),
                CONSTRAINT fk_crm_value_lead  FOREIGN KEY (lead_id)  REFERENCES app_crm_leads(id)         ON DELETE CASCADE,
                CONSTRAINT fk_crm_value_field FOREIGN KEY (field_id) REFERENCES app_crm_custom_fields(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
};
