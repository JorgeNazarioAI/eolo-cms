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

use App\Models\FormModel;
use App\Services\FormFieldRules;
use App\Core\Security;

/**
 * Admin panel for the dynamic form builder.
 *
 * Endpoints:
 *   GET  /admin/forms                           — list
 *   GET  /admin/forms/create                    — new form (basic info)
 *   POST /admin/forms/save                      — persist basic info
 *   GET  /admin/forms/edit/:id                  — drag&drop field builder
 *   POST /admin/forms/fields/:id                — replace fields (AJAX from builder)
 *   POST /admin/forms/delete/:id                — soft-delete
 *   GET  /admin/forms/submissions/:id           — inbox
 *   POST /admin/forms/submissions/:id/status/:sub — set status (read/replied/spam)
 *   POST /admin/forms/submissions/:id/delete/:sub  — hard delete one submission
 *   GET  /admin/forms/export/:id                — CSV download
 *   POST /admin/forms/purge                     — manual retention purge (SUPER_ADMIN)
 */
class FormsController extends BaseAdminController
{
    private FormModel $forms;

    public function __construct()
    {
        parent::__construct();
        $this->forms = new FormModel();
        $this->requireRole('CLIENT_ADMIN');
    }

    // ─── List ──────────────────────────────────────────────────────────────

    public function index()
    {
        $items = $this->forms->listForms();
        $this->twig('admin/forms/index', $this->adminLayoutData([
            'active_key' => 'forms',
            'title'      => __('forms_title'),
            'forms'      => $items,
            'flash'      => $this->flash(),
        ]));
    }

    // ─── Create ────────────────────────────────────────────────────────────

    public function create()
    {
        $this->twig('admin/forms/create', $this->adminLayoutData([
            'active_key' => 'forms',
            'title'      => __('forms_new_title'),
            'form'       => null,
        ]));
    }

    public function save()
    {
        $this->requirePost();
        $id    = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $title = trim((string) ($_POST['title'] ?? ''));
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($title === '') {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => false, 'error' => __('forms_error_required_title')]);
                exit;
            }
            $this->redirectFlash('error', __('forms_error_required_title'), $id ? '/admin/forms/edit/' . $id : '/admin/forms/create');
        }

        // Sanitize before persisting — drops bad hex, non-YouTube/Vimeo URLs,
        // non-image media ids, and out-of-enum values. Belt half of the
        // belt-and-suspenders strategy; FormSubmitController re-validates
        // on render so values that bypassed this layer still fail closed.
        $rawTheme = isset($_POST['theme']) && is_array($_POST['theme']) ? $_POST['theme'] : [];
        $themeJson = json_encode(\App\Services\ThemeSanitizer::sanitize($rawTheme));

        $data = [
            'title'           => $title,
            'description'     => trim((string) ($_POST['description'] ?? '')),
            'recipients'      => $this->sanitizeRecipients((string) ($_POST['recipients'] ?? '')),
            'success_message' => trim((string) ($_POST['success_message'] ?? __('forms_success_default'))),
            'email_notify'    => !empty($_POST['email_notify']),
            'is_enabled'      => !empty($_POST['is_enabled']),
            'retention_days'  => max(0, min(3650, (int) ($_POST['retention_days'] ?? 365))),
            'theme_json'      => $themeJson,
        ];

        try {
            if ($id > 0) {
                $existing = $this->forms->findById($id);
                if (!$existing) {
                    if ($isAjax) {
                        header('Content-Type: application/json');
                        echo json_encode(['ok' => false, 'error' => __('forms_error_not_found')]);
                        exit;
                    }
                    $this->redirectFlash('error', __('forms_error_not_found'), '/admin/forms');
                }
                if (isset($_POST['slug'])) {
                    $data['slug'] = $this->forms->generateUniqueSlug((string) $_POST['slug'], $id);
                }
                $this->forms->updateForm($id, $data);
                $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_UPDATE', 'custom_forms', $id, ['title' => $title]);
                
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode([
                        'ok' => true, 
                        'message' => __('forms_save_config'),
                        'slug' => $data['slug'] ?? $existing->slug
                    ]);
                    exit;
                }
                $this->redirectFlash('success', __('forms_success_updated'), '/admin/forms/edit/' . $id);
            } else {
                $data['slug'] = $this->forms->generateUniqueSlug($title);
                $newId = $this->forms->createForm($data);
                $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_CREATE', 'custom_forms', $newId, ['title' => $title, 'slug' => $data['slug']]);
                $this->redirectFlash('success', __('forms_success_created'), '/admin/forms/edit/' . $newId);
            }
        } catch (\Throwable $e) {
            if ($isAjax) {
                header('Content-Type: application/json');
                app_log('[forms] save failed: ' . $e->getMessage());
                echo json_encode(['ok' => false, 'error' => __('forms_error_save')]);
                exit;
            }
            app_log('[forms] save failed: ' . $e->getMessage());
            $this->redirectFlash('error', __('forms_error_save'), '/admin/forms');
        }
    }

    // ─── Edit (builder) ────────────────────────────────────────────────────

    public function edit($id)
    {
        $form = $this->forms->findById((int) $id);
        if (!$form) {
            $this->redirectFlash('error', __('forms_error_not_found'), '/admin/forms');
        }
        $fields = $this->forms->listFields((int) $id);
        $submissionCount = $this->forms->countSubmissions((int) $id);
        $newCount = $this->forms->countSubmissions((int) $id, 'new');

        $mediaModel = new \App\Models\MediaModel();
        $media = $mediaModel->getAll(null, 'image') ?: [];

        $this->twig('admin/forms/edit', $this->adminLayoutData([
            'active_key'       => 'forms',
            'title'            => sprintf(__('forms_edit_title'), $form->title),
            'form'             => $form,
            'fields'           => $fields,
            'field_types'      => FormFieldRules::availableTypes(),
            'flash'            => $this->flash(),
            'submission_count' => $submissionCount,
            'new_count'        => $newCount,
            'media'            => $media,
        ]));
    }

    public function saveFields($id)
    {
        $this->requirePost();
        $form = $this->forms->findById((int) $id);
        if (!$form) {
            http_response_code(404);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'code' => 'not_found', 'error' => __('forms_error_not_found')]);
            exit;
        }
        // Builder posts a JSON array under `fields`.
        $raw = $_POST['fields'] ?? '[]';
        $fields = json_decode((string) $raw, true);
        if (!is_array($fields)) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'code' => 'bad_payload', 'error' => __('forms_error_invalid_fields')]);
            exit;
        }

        // Sanitize + assign field_keys (unique per form).
        $clean = [];
        $usedKeys = [];
        foreach ($fields as $i => $f) {
            $type  = (string) ($f['field_type'] ?? 'text');
            if (!isset(FormFieldRules::availableTypes()[$type])) $type = 'text';
            $label = trim((string) ($f['label'] ?? ''));
            if ($label === '') $label = sprintf(__('forms_field_default_label'), $i + 1);
            $key = (string) ($f['field_key'] ?? '');
            if ($key === '') $key = self::slugifyKey($label);
            if (isset($usedKeys[$key])) $key = $key . '_' . ($i + 1);
            $usedKeys[$key] = true;

            $clean[] = [
                'field_key'   => substr($key, 0, 80),
                'label'       => substr($label, 0, 200),
                'field_type'  => $type,
                'placeholder' => substr((string) ($f['placeholder'] ?? ''), 0, 200),
                'help_text'   => substr((string) ($f['help_text']   ?? ''), 0, 500),
                'is_required' => !empty($f['is_required']),
                'sort_order'  => $i,
                'options'     => isset($f['options'])    && is_array($f['options'])    ? $f['options']    : null,
                'validation'  => isset($f['validation']) && is_array($f['validation']) ? $f['validation'] : null,
            ];
        }

        try {
            $this->forms->replaceFields((int) $id, $clean);
            $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_FIELDS_UPDATE', 'custom_forms', (int) $id, ['count' => count($clean)]);
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'count' => count($clean)]);
            exit;
        } catch (\Throwable $e) {
            http_response_code(500);
            header('Content-Type: application/json');
            app_log('[forms] field save failed: ' . $e->getMessage(), ['form_id' => (int) $id]);
            echo json_encode(['ok' => false, 'error' => __('forms_error_fields_save')]);
            exit;
        }
    }

    // ─── Delete ────────────────────────────────────────────────────────────

    public function delete($id)
    {
        $this->requirePost();
        $form = $this->forms->findById((int) $id);
        if (!$form) {
            $this->redirectFlash('error', __('forms_error_not_found'), '/admin/forms');
        }
        $this->forms->softDeleteForm((int) $id);
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_DELETE', 'custom_forms', (int) $id);
        $this->redirectFlash('success', __('forms_success_archived'), '/admin/forms');
    }

    // ─── Trash (papelera) ──────────────────────────────────────────────────

    public function trash()
    {
        $items = $this->forms->listTrash();
        $this->twig('admin/forms/trash', $this->adminLayoutData([
            'active_key' => 'forms',
            'title'      => __('forms_trash_title'),
            'forms'      => $items,
            'flash'      => $this->flash(),
        ]));
    }

    public function restore($id)
    {
        $this->requirePost();
        $this->forms->restoreForm((int) $id);
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_RESTORE', 'custom_forms', (int) $id);
        $this->redirectFlash('success', __('forms_success_restored'), '/admin/forms/trash');
    }

    public function permanentDelete($id)
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $this->forms->permanentDeleteForm((int) $id);
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_PERMANENT_DELETE', 'custom_forms', (int) $id);
        $this->redirectFlash('success', __('forms_success_deleted'), '/admin/forms/trash');
    }

    // ─── Inbox ─────────────────────────────────────────────────────────────

    public function submissions($id)
    {
        $form = $this->forms->findById((int) $id);
        if (!$form) {
            $this->redirectFlash('error', __('forms_error_not_found'), '/admin/forms');
        }
        $status = (string) ($_GET['status'] ?? '');
        $search = trim((string) ($_GET['q'] ?? ''));
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $per    = 25;
        $offset = ($page - 1) * $per;

        $total = $this->forms->countSubmissions((int) $id, $status, $search);
        $rows  = $this->forms->listSubmissions((int) $id, $offset, $per, $status, $search);
        $fields = $this->forms->listFields((int) $id);

        // Pre-decode data_json so Twig only reads.
        foreach ($rows as $r) {
            $r->data = json_decode((string) $r->data_json, true) ?: [];
        }

        $this->twig('admin/forms/submissions', $this->adminLayoutData([
            'active_key' => 'forms',
            'title'      => sprintf(__('forms_responses_title'), $form->title),
            'form'       => $form,
            'fields'     => $fields,
            'rows'       => $rows,
            'total'      => $total,
            'page'       => $page,
            'pages'      => max(1, (int) ceil($total / $per)),
            'status'     => $status,
            'search'     => $search,
            'flash'      => $this->flash(),
        ]));
    }

    public function submissionStatus($id, $sub)
    {
        $this->requirePost();
        $status = (string) ($_POST['status'] ?? '');
        if (!in_array($status, ['new', 'read', 'replied', 'spam'], true)) {
            $this->redirectFlash('error', __('forms_error_invalid_status'), '/admin/forms/submissions/' . (int) $id);
        }
        $this->forms->setSubmissionStatus((int) $sub, $status);
        $this->redirectFlash('success', __('forms_success_status_updated'), '/admin/forms/submissions/' . (int) $id);
    }

    public function submissionDelete($id, $sub)
    {
        $this->requirePost();
        $this->forms->deleteSubmission((int) $sub);
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_SUBMISSION_DELETE', 'custom_form_submissions', (int) $sub);
        $this->redirectFlash('success', __('forms_success_response_deleted'), '/admin/forms/submissions/' . (int) $id);
    }

    public function retrySubmission($id, $sub)
    {
        $this->requirePost();
        try {
            $ok = (new \App\Services\FormDeliveryService())->deliver((int) $sub);
        } catch (\Throwable $e) {
            app_log('[forms] retry could not be confirmed: ' . $e->getMessage(), ['submission_id' => (int) $sub]);
            $ok = false;
        }
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_EMAIL_RETRY', 'custom_form_submissions', (int) $sub, ['ok' => $ok]);
        $this->redirectFlash($ok ? 'success' : 'error', $ok ? __('forms_success_mail_sent') : __('forms_error_mail_unconfirmed'), '/admin/forms/submissions/' . (int) $id);
    }

    // ─── Export CSV ────────────────────────────────────────────────────────

    public function export($id)
    {
        $form = $this->forms->findById((int) $id);
        if (!$form) { http_response_code(404); die(__('forms_error_export_not_found')); }

        $fields = $this->forms->listFields((int) $id);
        $rows   = $this->forms->listSubmissions((int) $id, 0, 10000, '', ''); // cap at 10k

        $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_EXPORT_CSV', 'custom_forms', (int) $id, ['rows' => count($rows)]);

        $filename = 'form-' . $form->slug . '-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        // UTF-8 BOM so Excel renders accents correctly.
        fwrite($out, "\xEF\xBB\xBF");

        $header = ['id', 'created_at', 'status', 'email_status'];
        foreach ($fields as $f) $header[] = $f->label;
        fputcsv($out, $header);

        foreach ($rows as $r) {
            $data = json_decode((string) $r->data_json, true) ?: [];
            $line = [
                $r->id,
                $r->created_at,
                $r->status,
                $r->email_status,
            ];
            foreach ($fields as $f) {
                $line[] = isset($data[$f->field_key]) ? (string) $data[$f->field_key] : '';
            }
            fputcsv($out, $line);
        }
        fclose($out);
        exit;
    }

    // ─── Retention purge ───────────────────────────────────────────────────

    public function purge()
    {
        $this->requirePost();
        $this->requireRole('SUPER_ADMIN');
        $n = $this->forms->purgeOldSubmissions();
        $this->auditModel->log($_SESSION['user_id'] ?? null, 'FORM_PURGE', 'custom_form_submissions', null, ['deleted' => $n]);
        $this->redirectFlash('success', sprintf(__('forms_purged_count'), $n), '/admin/forms');
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    private function sanitizeRecipients(string $raw): string
    {
        $parts = preg_split('/[,;]/', $raw) ?: [];
        $clean = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '' && filter_var($p, FILTER_VALIDATE_EMAIL)) {
                $clean[] = $p;
            }
        }
        return implode(', ', array_unique($clean));
    }

    private static function slugifyKey(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/[^a-z0-9]+/', '_', $s) ?? '';
        $s = trim($s, '_');
        return $s !== '' ? substr($s, 0, 80) : 'field';
    }

    private function redirectFlash(string $kind, string $msg, string $path): void
    {
        $url = URLROOT . $path . (strpos($path, '?') === false ? '?' : '&')
             . 'flash_kind=' . urlencode($kind) . '&flash_msg=' . urlencode($msg);
        header('Location: ' . $url);
        exit;
    }

    private function flash(): ?array
    {
        $k = $_GET['flash_kind'] ?? null;
        if (!$k) return null;
        return [
            'kind' => in_array($k, ['success', 'error', 'warning'], true) ? $k : 'info',
            'msg'  => (string) ($_GET['flash_msg'] ?? ''),
        ];
    }
}
