<?php
namespace App\Apps\EoloCrm\Controllers;

use App\Apps\EoloCrm\Helpers\Money;
use App\Apps\EoloCrm\Models\CustomFieldModel;
use App\Apps\EoloCrm\Models\LeadModel;
use App\Apps\EoloCrm\Models\NoteModel;
use App\Controllers\Admin\BaseAdminController;
use App\Core\Database;

/**
 * Panel admin de Eolo Leads. Extiende BaseAdminController para heredar auth,
 * CSRF (auto-verificado en POST) y el chrome del admin. Todas las acciones
 * exigen el rol CLIENT_ADMIN.
 *
 * Las vistas (@app_eolo_crm/*) las registró CRMApp::register() en el boot.
 */
class CRMAdminController extends BaseAdminController
{
    private LeadModel $leads;
    private NoteModel $notes;
    private CustomFieldModel $fields;

    public function __construct()
    {
        parent::__construct();
        $this->leads  = new LeadModel();
        $this->notes  = new NoteModel();
        $this->fields = new CustomFieldModel();
    }

    /** Settings crudos del CRM (apps.settings). */
    private function crmSettings(): array
    {
        try {
            $s = (new \App\Models\AppModel())->getSettings('eolo-crm');
            return is_object($s) ? (array) $s : (is_array($s) ? $s : []);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Metadatos de divisa resueltos (código/custom + decimales) para las vistas. */
    private function currency(): array
    {
        return Money::resolve($this->crmSettings());
    }

    // ── Configuración del CRM ─────────────────────────────────────────────
    public function settings(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $s = $this->crmSettings();
        $this->twig('@app_eolo_crm/settings', $this->adminLayoutData([
            'active_key'  => 'app.eolo-crm',
            'title'       => 'Leads (CRM) — Configuración',
            'currencies'  => Money::CURRENCIES,
            'currency'    => Money::normalize($s['currency'] ?? null),
            'decimals'    => max(0, min(2, (int) ($s['decimals'] ?? 0))),
            'custom'      => (array) ($s['custom'] ?? []),
            'saved'       => isset($_GET['saved']),
        ]));
    }

    public function saveSettings(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();

        $apps = new \App\Models\AppModel();
        $cur  = $this->crmSettings();
        $cur['currency'] = Money::normalize($_POST['currency'] ?? null);
        $cur['decimals'] = max(0, min(2, (int) ($_POST['decimals'] ?? 0)));
        $cur['custom']   = [
            'symbol'   => mb_substr(trim((string) ($_POST['custom_symbol'] ?? '')), 0, 6),
            'position' => (($_POST['custom_position'] ?? 'after') === 'before') ? 'before' : 'after',
            'dec'      => mb_substr((string) ($_POST['custom_dec'] ?? ','), 0, 1) ?: ',',
            'thou'     => mb_substr((string) ($_POST['custom_thou'] ?? '.'), 0, 1),
        ];
        $apps->setSettings('eolo-crm', $cur);
        $this->auditModel->log($this->currentUser->id, 'CRM_SETTINGS', 'apps', null, $cur);
        header('Location: ' . URLROOT . '/admin/apps/eolo-crm/settings?saved=1');
        exit;
    }

    // ── Kanban ───────────────────────────────────────────────────────────
    public function index(): void
    {
        $this->requireRole('CLIENT_ADMIN');

        $formId  = isset($_GET['form_id']) && $_GET['form_id'] !== '' ? (int) $_GET['form_id'] : null;
        $grouped = $this->leads->grouped($formId);
        $total   = array_sum(array_map('count', $grouped));

        $forms = [];
        try {
            $forms = (new \App\Models\FormModel())->listForms();
        } catch (\Throwable $e) {
            // El módulo de formularios podría no estar presente; el selector se omite.
        }

        $this->twig('@app_eolo_crm/kanban', $this->adminLayoutData([
            'active_key' => 'app.eolo-crm',
            'title'      => 'Leads (CRM)',
            'columns'    => $this->columnsMeta(),
            'grouped'    => $grouped,
            'total'      => $total,
            'stats'      => $this->leads->stats($formId),
            'cur'        => $this->currency(),
            'forms'      => $forms,
            'form_id'    => $formId,
        ]));
    }

    // ── Dashboard (visualización / métricas) ─────────────────────────────
    public function dashboard(): void
    {
        $this->requireRole('CLIENT_ADMIN');

        $formId = isset($_GET['form_id']) && $_GET['form_id'] !== '' ? (int) $_GET['form_id'] : null;
        $stats  = $this->leads->stats($formId);

        $forms = [];
        try {
            $forms = (new \App\Models\FormModel())->listForms();
        } catch (\Throwable $e) {
            // El módulo de formularios podría no estar presente; el selector se omite.
        }

        $this->twig('@app_eolo_crm/dashboard', $this->adminLayoutData([
            'active_key' => 'app.eolo-crm',
            'title'      => 'Leads (CRM) — Panel',
            'columns'    => $this->columnsMeta(),
            'stats'      => $stats,
            'cur'        => $this->currency(),
            'forms'      => $forms,
            'form_id'    => $formId,
        ]));
    }

    // ── Vista de tabla (filtros + búsqueda + orden) ──────────────────────
    public function table(): void
    {
        $this->requireRole('CLIENT_ADMIN');

        $formId = isset($_GET['form_id']) && $_GET['form_id'] !== '' ? (int) $_GET['form_id'] : null;
        $status = isset($_GET['status']) && $_GET['status'] !== '' ? (string) $_GET['status'] : null;
        $search = isset($_GET['q']) ? (string) $_GET['q'] : '';
        $sort   = isset($_GET['sort']) ? (string) $_GET['sort'] : 'created_at';
        $dir    = isset($_GET['dir']) && strtolower($_GET['dir']) === 'asc' ? 'asc' : 'desc';

        $rows = $this->leads->filter([
            'form_id' => $formId,
            'status'  => $status,
            'search'  => $search,
            'sort'    => $sort,
            'dir'     => $dir,
        ]);

        $forms = [];
        try {
            $forms = (new \App\Models\FormModel())->listForms();
        } catch (\Throwable $e) {
            // Sin módulo de formularios el selector se omite.
        }

        $this->twig('@app_eolo_crm/table', $this->adminLayoutData([
            'active_key' => 'app.eolo-crm',
            'title'      => 'Leads (CRM) — Tabla',
            'columns'    => $this->columnsMeta(),
            'rows'       => $rows,
            'forms'      => $forms,
            'form_id'    => $formId,
            'f_status'   => $status,
            'q'          => $search,
            'sort'       => $sort,
            'dir'        => $dir,
            'cur'        => $this->currency(),
        ]));
    }

    // ── Importar CSV ─────────────────────────────────────────────────────
    public function importForm(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->twig('@app_eolo_crm/import', $this->adminLayoutData([
            'active_key' => 'app.eolo-crm',
            'title'      => 'Leads (CRM) — Importar',
            'report'     => $_SESSION['crm_import_report'] ?? null,
        ]));
        unset($_SESSION['crm_import_report']);
    }

    public function importSubmit(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();

        $report = ['imported' => 0, 'skipped' => 0, 'errors' => 0, 'messages' => []];

        if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            $report['messages'][] = 'No se recibió ningún archivo.';
            $this->finishImport($report);
        }

        $fh = fopen($_FILES['file']['tmp_name'], 'r');
        if (!$fh) {
            $report['messages'][] = 'No se pudo leer el archivo.';
            $this->finishImport($report);
        }

        // Cabecera → índice de columna, tolerante a nombres ES/EN.
        $header = fgetcsv($fh);
        if ($header === false) {
            fclose($fh);
            $report['messages'][] = 'El archivo está vacío.';
            $this->finishImport($report);
        }
        // Quita BOM de la primera celda.
        if (isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        }
        $map = $this->mapHeader($header);
        if (!isset($map['client_email']) && !isset($map['client_name']) && !isset($map['title'])) {
            fclose($fh);
            $report['messages'][] = 'No se reconoció ninguna columna (necesitas al menos nombre, email o título).';
            $this->finishImport($report);
        }

        $statusAliases = [
            'nuevo' => 'new', 'new' => 'new',
            'contactado' => 'contacted', 'contacted' => 'contacted',
            'en proceso' => 'in_progress', 'in_progress' => 'in_progress', 'en_proceso' => 'in_progress',
            'ganado' => 'won', 'won' => 'won',
            'perdido' => 'lost', 'lost' => 'lost',
        ];

        $line = 1;
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue; // fila vacía
            }
            $get = fn ($key) => isset($map[$key]) && isset($row[$map[$key]]) ? trim((string) $row[$map[$key]]) : '';

            $email = $get('client_email');
            $name  = $get('client_name');
            $title = $get('title');
            if ($email === '' && $name === '' && $title === '') {
                $report['skipped']++;
                continue;
            }
            // Dedupe por email.
            if ($email !== '' && $this->leads->existsByEmail($email)) {
                $report['skipped']++;
                continue;
            }

            $rawStatus = strtolower($get('status'));
            $status    = $statusAliases[$rawStatus] ?? 'new';
            $value     = (float) str_replace([',', ' ', '€'], ['.', '', ''], $get('value'));

            $id = $this->leads->createManual([
                'title'        => $title !== '' ? $title : ($name !== '' ? ('Lead: ' . $name) : 'Lead importado'),
                'client_name'  => $name ?: null,
                'client_email' => $email ?: null,
                'client_phone' => $get('client_phone') ?: null,
                'status'       => $status,
                'value'        => $value,
            ]);
            if ($id) {
                $report['imported']++;
            } else {
                $report['errors']++;
                if (count($report['messages']) < 5) {
                    $report['messages'][] = "Fila {$line}: no se pudo insertar.";
                }
            }
        }
        fclose($fh);

        $this->auditModel->log($this->currentUser->id, 'CRM_IMPORT', 'app_crm_leads', null, $report);
        $this->finishImport($report);
    }

    /** Mapea encabezados CSV (ES/EN) a columnas de lead. */
    private function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $i => $h) {
            $h = strtolower(trim((string) $h));
            if (preg_match('/nombre|name|contacto/', $h) && !isset($map['client_name'])) {
                $map['client_name'] = $i;
            } elseif (preg_match('/e-?mail|correo/', $h)) {
                $map['client_email'] = $i;
            } elseif (preg_match('/tel|phone|celular|movil|whatsapp/', $h)) {
                $map['client_phone'] = $i;
            } elseif (preg_match('/estado|status|etapa/', $h)) {
                $map['status'] = $i;
            } elseif (preg_match('/valor|value|importe|monto/', $h)) {
                $map['value'] = $i;
            } elseif (preg_match('/titulo|título|title|asunto/', $h)) {
                $map['title'] = $i;
            }
        }
        return $map;
    }

    /** Guarda el informe en sesión y redirige al formulario de importación. */
    private function finishImport(array $report): void
    {
        $_SESSION['crm_import_report'] = $report;
        header('Location: ' . URLROOT . '/admin/apps/eolo-crm/import');
        exit;
    }

    // ── Gestión de campos personalizados ─────────────────────────────────
    public function fields(): void
    {
        $this->requireRole('CLIENT_ADMIN');

        $edit = null;
        if (!empty($_GET['edit'])) {
            $edit = $this->fields->find((int) $_GET['edit']);
        }

        $this->twig('@app_eolo_crm/fields', $this->adminLayoutData([
            'active_key' => 'app.eolo-crm',
            'title'      => 'Leads (CRM) — Campos',
            'fields'     => $this->fields->all(),
            'types'      => CustomFieldModel::TYPES,
            'edit'       => $edit,
        ]));
    }

    public function saveField(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();

        $id    = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $label = trim((string) ($_POST['label'] ?? ''));
        $type  = (string) ($_POST['type'] ?? 'text');
        $opts  = trim((string) ($_POST['options'] ?? ''));
        $sort  = (int) ($_POST['sort_order'] ?? 0);

        if ($label === '') {
            header('Location: ' . URLROOT . '/admin/apps/eolo-crm/fields?error=1');
            exit;
        }
        $this->fields->save($id, $label, $type, $opts, $sort);
        header('Location: ' . URLROOT . '/admin/apps/eolo-crm/fields?saved=1');
        exit;
    }

    public function deleteField($id): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();
        $this->fields->delete((int) $id);
        header('Location: ' . URLROOT . '/admin/apps/eolo-crm/fields?deleted=1');
        exit;
    }

    // ── AJAX: mover de columna + reordenar ───────────────────────────────
    public function updateStatus(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();

        $body       = $this->jsonBody();
        $leadId     = (int) ($body['leadId'] ?? 0);
        $status     = (string) ($body['status'] ?? '');
        $orderedIds = is_array($body['orderedIds'] ?? null) ? $body['orderedIds'] : [];

        if ($leadId <= 0 || $status === '') {
            $this->json(['status' => 'error', 'message' => 'Datos incompletos'], 422);
        }

        $ok = $this->leads->moveAndReorder($leadId, $status, $orderedIds);
        $this->json($ok
            ? ['status' => 'ok']
            : ['status' => 'error', 'message' => 'No se pudo actualizar'], $ok ? 200 : 400);
    }

    // ── Detalle de un lead (JSON para el modal) ──────────────────────────
    public function show($id): void
    {
        $this->requireRole('CLIENT_ADMIN');

        $lead = $this->leads->find((int) $id);
        if (!$lead) {
            $this->json(['status' => 'error', 'message' => 'Lead no encontrado'], 404);
        }

        $this->json([
            'status'        => 'ok',
            'lead'          => $lead,
            'statuses'      => $this->columnsMeta(),
            'currency'      => $this->currency(),
            'notes'         => $this->notes->forLead((int) $lead->id),
            'submission'    => $this->submissionData($lead->submission_id),
            'custom_fields' => $this->fields->fieldsWithValues((int) $lead->id),
        ]);
    }

    // ── Guardar una nota de seguimiento ──────────────────────────────────
    public function addNote($id): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();

        $lead = $this->leads->find((int) $id);
        if (!$lead) {
            $this->json(['status' => 'error', 'message' => 'Lead no encontrado'], 404);
        }

        $body = $this->jsonBody();
        $note = trim((string) ($body['note'] ?? ''));
        if ($note === '') {
            $this->json(['status' => 'error', 'message' => 'La nota está vacía'], 422);
        }

        $userId  = isset($this->currentUser->id) ? (int) $this->currentUser->id : null;
        $noteId  = $this->notes->add((int) $lead->id, $userId, $note);

        $this->json([
            'status' => 'ok',
            'note'   => [
                'id'          => $noteId,
                'note'        => $note,
                'author_name' => $this->currentUser->name ?? null,
                'created_at'  => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    // ── Editar valor / datos de contacto ─────────────────────────────────
    public function updateValue($id): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();

        $lead = $this->leads->find((int) $id);
        if (!$lead) {
            $this->json(['status' => 'error', 'message' => 'Lead no encontrado'], 404);
        }

        $body   = $this->jsonBody();
        $fields = [];
        foreach (['title', 'client_name', 'client_email', 'client_phone'] as $col) {
            if (array_key_exists($col, $body)) {
                $fields[$col] = trim((string) $body[$col]);
            }
        }
        if (array_key_exists('value', $body)) {
            $fields['value'] = round((float) $body['value'], 2);
        }
        if (array_key_exists('status', $body) && in_array($body['status'], LeadModel::STATUSES, true)) {
            $fields['status'] = $body['status'];
        }

        $ok = $fields ? $this->leads->updateDetails((int) $lead->id, $fields) : false;

        // Campos personalizados (Fase 3): mapa { field_id: valor }.
        if (isset($body['custom']) && is_array($body['custom'])) {
            $this->fields->setValues((int) $lead->id, $body['custom']);
            $ok = true;
        }

        $this->json($ok
            ? ['status' => 'ok']
            : ['status' => 'error', 'message' => 'Sin cambios válidos'], $ok ? 200 : 422);
    }

    public function createLead(): void
    {
        $this->requireRole('CLIENT_ADMIN');
        $this->requirePost();

        $body  = $this->jsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '') {
            $this->json(['status' => 'error', 'message' => 'El título es requerido'], 422);
        }

        $id = $this->leads->createManual([
            'title'        => $title,
            'client_name'  => trim((string) ($body['client_name'] ?? '')) ?: null,
            'client_email' => trim((string) ($body['client_email'] ?? '')) ?: null,
            'client_phone' => trim((string) ($body['client_phone'] ?? '')) ?: null,
            'status'       => trim((string) ($body['status'] ?? 'new')),
            'value'        => round((float) ($body['value'] ?? 0), 2),
        ]);

        if ($id > 0) {
            $this->auditModel->log($this->currentUser->id, 'CRM_CREATE_LEAD', 'app_crm_leads', $id, $body);
            $this->json(['status' => 'ok', 'leadId' => $id]);
        } else {
            $this->json(['status' => 'error', 'message' => 'Error interno al guardar en base de datos'], 500);
        }
    }

    // ── Exportar CSV ─────────────────────────────────────────────────────
    public function export(): void
    {
        $this->requireRole('CLIENT_ADMIN');

        $formId = isset($_GET['form_id']) && $_GET['form_id'] !== '' ? (int) $_GET['form_id'] : null;
        $rows   = $this->leads->all($formId);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="leads-' . date('Ymd-His') . '.csv"');

        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF"); // BOM para Excel
        fputcsv($out, ['ID', 'Título', 'Nombre', 'Email', 'Teléfono', 'Estado', 'Valor', 'Creado']);
        foreach ($rows as $r) {
            fputcsv($out, array_map([$this, 'csvSafe'], [
                $r->id, $r->title, $r->client_name, $r->client_email,
                $r->client_phone, $r->status, $r->value, $r->created_at,
            ]));
        }
        fclose($out);
        exit;
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** Metadatos de columnas para pintar el Kanban (orden + etiqueta + color). */
    private function columnsMeta(): array
    {
        return [
            ['key' => 'new',         'label' => 'Nuevo',      'color' => '#3b82f6'],
            ['key' => 'contacted',   'label' => 'Contactado', 'color' => '#8b5cf6'],
            ['key' => 'in_progress', 'label' => 'En proceso', 'color' => '#f59e0b'],
            ['key' => 'won',         'label' => 'Ganado',     'color' => '#10b981'],
            ['key' => 'lost',        'label' => 'Perdido',    'color' => '#ef4444'],
        ];
    }

    /** Lee el data_json original del envío de formulario asociado, si existe. */
    private function submissionData($submissionId): ?array
    {
        if (!$submissionId) {
            return null;
        }
        try {
            $db = Database::getInstance();
            $db->query('SELECT data_json FROM custom_form_submissions WHERE id = :id LIMIT 1');
            $db->bind(':id', (int) $submissionId);
            $row = $db->single();
            if (!$row) {
                return null;
            }
            $data = json_decode((string) $row->data_json, true);
            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Decodifica el cuerpo JSON de una petición AJAX (o cae a $_POST). */
    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST ?: [];
    }

    /** Anti CSV-injection: neutraliza celdas que empiecen por = + - @. */
    private function csvSafe($value): string
    {
        $value = (string) $value;
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }
        return $value;
    }

    /** Respuesta JSON y fin de la petición. */
    protected function json(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}
