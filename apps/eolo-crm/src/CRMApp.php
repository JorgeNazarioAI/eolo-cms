<?php
namespace App\Apps\EoloCrm;

use App\Apps\EoloCrm\Helpers\LeadParser;
use App\Apps\EoloCrm\Models\LeadModel;
use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;
use App\Core\Database;

/**
 * Eolo Leads — CRM compacto integrado de forma nativa en Eolo Web.
 *
 *   • Admin  — ítem en el sidebar (sección "content-design") + vista Kanban
 *   • Hooks  — escucha `form.submitted` para crear leads automáticamente
 *   • Tables — app_crm_leads y app_crm_lead_notes, creadas al instalar
 *
 * El CRM reúne leads capturados por formularios o importados por CSV.
 * La administración dispone de Kanban, tabla, métricas, notas y gestión de campos.
 */
final class CRMApp extends AbstractApp
{
    public const SLUG = 'eolo-crm';

    public function register(AppContext $ctx): void
    {
        // Hace renderizables las vistas como @app_eolo_crm/* y permite a sus
        // controladores extender los layouts del core.
        $ctx->registerViews();

        // ── Admin: ítem del sidebar bajo "Apps" ──────────────────────────
        $ctx->sidebarItem([
            'key'     => 'app.eolo-crm',
            'label'   => 'Leads (CRM)',
            'icon'    => 'users-2',
            'url'     => $ctx->url('admin/apps/eolo-crm'),
            'tooltip' => 'Gestiona tus oportunidades de venta y haz seguimiento a prospectos',
        ], 'apps');

        // ── Rutas admin (protegidas por rol CLIENT_ADMIN en el controlador) ─
        $r = $ctx->router;
        $base = 'App\Apps\EoloCrm\Controllers\CRMAdminController@';
        $r->add('admin/apps/eolo-crm',                     $base . 'index');        // Kanban
        $r->add('admin/apps/eolo-crm/dashboard',           $base . 'dashboard');    // Panel / métricas
        $r->add('admin/apps/eolo-crm/table',               $base . 'table');        // Vista de tabla
        $r->add('admin/apps/eolo-crm/fields',              $base . 'fields');       // Gestión de campos
        $r->add('admin/apps/eolo-crm/fields/save',         $base . 'saveField', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
        $r->add('admin/apps/eolo-crm/fields/delete/:id',   $base . 'deleteField', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
        $r->add('admin/apps/eolo-crm/import',              $base . 'importForm');   // subir CSV (GET)
        $r->add('admin/apps/eolo-crm/import/submit',       $base . 'importSubmit', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']); // procesar (POST)
        $r->add('admin/apps/eolo-crm/settings',            $base . 'settings');     // configuración
        $r->add('admin/apps/eolo-crm/settings/save',       $base . 'saveSettings', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
        $r->add('admin/apps/eolo-crm/update-status',       $base . 'updateStatus', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']); // estado + orden (AJAX)
        $r->add('admin/apps/eolo-crm/lead/:id',            $base . 'show');         // detalle (JSON)
        $r->add('admin/apps/eolo-crm/lead/:id/note',       $base . 'addNote', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
        $r->add('admin/apps/eolo-crm/lead/:id/update-value', $base . 'updateValue', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
        $r->add('admin/apps/eolo-crm/lead/create',         $base . 'createLead', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
        $r->add('admin/apps/eolo-crm/export',              $base . 'export');       // CSV

        // ── Hook: captura automática de leads desde formularios ──────────
        // Firma real: ($submissionId, $form, $cleanData, $isSpam).
        $ctx->hooks->addAction('form.submitted', function ($submissionId, $form, $cleanData, $isSpam) {
            if ($isSpam) {
                return; // No crear leads para envíos marcados como spam.
            }
            $this->captureLead((int) $submissionId, $form, (array) $cleanData);
        });
    }

    /**
     * Limpieza al desinstalar: el runner de migraciones NO elimina tablas, así
     * que los DROP van aquí. Orden: primero las notas (FK) y luego los leads.
     */
    public function onUninstall(AppContext $ctx): void
    {
        try {
            $db = Database::getInstance();
            // Orden: primero las que tienen FK hacia leads/fields.
            foreach (['app_crm_lead_values', 'app_crm_lead_notes', 'app_crm_custom_fields', 'app_crm_leads'] as $t) {
                $db->query('DROP TABLE IF EXISTS ' . $t);
                $db->execute();
            }
        } catch (\Throwable $e) {
            app_log('[eolo-crm] uninstall cleanup failed: ' . $e->getMessage());
        }
    }

    /**
     * Inserta un lead a partir de un envío de formulario, delegando el mapeo de
     * campos en LeadParser y la persistencia en LeadModel. Nunca lanza hacia el
     * request: ante cualquier error solo registra en el log.
     */
    private function captureLead(int $submissionId, $form, array $data): void
    {
        try {
            $leads = new LeadModel();
            if ($leads->existsForSubmission($submissionId)) {
                return; // Respaldo al UNIQUE(submission_id): evita duplicados.
            }

            $formId = isset($form->id) ? (int) $form->id : null;
            $parsed = LeadParser::map($data, $form);
            $leads->createFromSubmission($submissionId, $formId, $parsed);
        } catch (\Throwable $e) {
            // El UNIQUE(submission_id) también puede rechazar duplicados: esperado.
            app_log('[eolo-crm] captureLead failed (sub ' . $submissionId . '): ' . $e->getMessage());
        }
    }
}
