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

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Security;
use App\Core\CommentSpamFilter;
use App\Models\FormModel;
use App\Services\FormFieldRules;

/**
 * Public endpoint that receives dynamic-form submissions.
 *
 * Routes:
 *   GET  /form/:slug           — render a standalone landing page for the form
 *   POST /form/:slug/submit    — process a submission (form action)
 *   POST /api/forms/:slug/submit — JSON-only variant for headless / AJAX usage
 *
 * Security pipeline (per submission):
 *   1. CSRF (session token) — same mechanism comments use
 *   2. Honeypot              ┐
 *   3. Time-trap             │  Reused from CommentSpamFilter via a synthetic
 *   4. Rate-limit per IP     │  payload that maps form fields → name/email/content
 *   5. Length/URL/blacklist  ┘
 *   6. Per-field validation  (FormFieldRules — type-aware, server-side)
 *   7. GDPR IP hashing       (sha256 + EOLO_ENCRYPTION_KEY)
 *   8. Email delivery        (header-injection safe; failures don't lose data)
 *
 * Everything that survives the gauntlet is persisted in custom_form_submissions.
 * Anything that fails returns a safe error message — never leaks why (so spam
 * bots don't learn what to bypass).
 */
class FormSubmitController extends Controller
{
    private FormModel $forms;

    public function __construct()
    {
        $this->forms = new FormModel();
    }

    // ─── Standalone landing page render ────────────────────────────────────

    public function show(string $slug): void
    {
        $form = $this->forms->findBySlug($slug);
        if (!$form) {
            http_response_code(404);
            $this->twig('errors/404', $this->frontendLayoutData(['title' => 'Formulario no encontrado']));
            return;
        }
        $fields = $this->forms->listFields((int) $form->id);

        // Re-sanitize on render — suspenders half of the defense. Catches
        // values that bypassed save-time validation (direct DB edits,
        // pre-fix legacy rows) so the XSS-CSS class of bug is hard-stopped
        // before any value reaches Twig.
        $theme = null;
        if (!empty($form->theme_json)) {
            $rawTheme = json_decode((string) $form->theme_json, true);
            if (is_array($rawTheme)) {
                $theme = \App\Services\ThemeSanitizer::sanitize($rawTheme);
                // Resolve image media id → URL for Twig consumption.
                if (!empty($theme['background_media_id'])) {
                    $mediaItem = (new \App\Models\MediaModel())->findById((int) $theme['background_media_id']);
                    if ($mediaItem) {
                        $theme['background_image_url'] = $mediaItem->url;
                    }
                }
                // Resolve YouTube / Vimeo embed ids — videoUrlOrEmpty
                // already guaranteed it's one of the two recognized hosts.
                if (!empty($theme['video_url'])) {
                    $theme['youtube_id'] = \App\Core\SectionPresenter::parseYouTubeId($theme['video_url']);
                    $vimeo = \App\Core\SectionPresenter::parseVimeo($theme['video_url']);
                    $theme['vimeo_id'] = $vimeo['id'];
                    $theme['vimeo_h']  = $vimeo['h'];
                }
                if (!empty($theme['header_video_url'])) {
                    $theme['header_video_youtube_id'] = \App\Core\SectionPresenter::parseYouTubeId($theme['header_video_url']);
                    $vimeoHeader = \App\Core\SectionPresenter::parseVimeo($theme['header_video_url']);
                    $theme['header_video_vimeo_id'] = $vimeoHeader['id'];
                    $theme['header_video_vimeo_h']  = $vimeoHeader['h'];
                }
            }
        }

        $this->twig('forms/show', $this->frontendLayoutData([
            'title'    => $form->title,
            'meta_desc'=> (string) ($form->description ?? ''),
            'form'     => $form,
            'fields'   => $fields,
            'csrf'     => Security::csrfToken(),
            'form_t'   => (int) (microtime(true) * 1000),
            'submission_token' => bin2hex(random_bytes(24)),
            'flash'    => $this->flash(),
            'theme'    => $theme,
        ]));
    }

    // ─── HTML submit (form action='/form/:slug/submit') ───────────────────

    public function submit(string $slug): void
    {
        $result = $this->process($slug);
        if (($_GET['format'] ?? '') === 'json' || $this->wantsJson()) {
            header('Content-Type: application/json');
            echo json_encode($result);
            exit;
        }
        $back = '/form/' . urlencode($slug);
        $qs = '?flash_kind=' . ($result['ok'] ? 'success' : 'error')
            . '&flash_msg=' . urlencode($result['message']);
        header('Location: ' . URLROOT . $back . $qs);
        exit;
    }

    // ─── API JSON endpoint (CORS-friendly, headless) ───────────────────────

    public function apiSubmit(string $slug): void
    {
        // Permissive CORS — only POST is supported; preflight is rare for
        // simple form submissions. Lock down via Origin allowlist if you
        // want stricter behavior.
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST');
        $result = $this->process($slug);
        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    // ─── Core pipeline ─────────────────────────────────────────────────────

    private function process(string $slug): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return $this->fail('Método no permitido.');
        }

        $form = $this->forms->findBySlug($slug);
        if (!$form) return $this->fail('Formulario no encontrado.');

        // 1. CSRF — uses the session token like blog comments do.
        $token = $_POST['csrf_token'] ?? '';
        if (!Security::verifyCsrf($token)) {
            return $this->fail('La sesión expiró. Recarga la página y reenvía.');
        }

        $fields = $this->forms->listFields((int) $form->id);
        if (!$fields) return $this->fail('El formulario aún no tiene campos.');

        // 2-5. Reuse CommentSpamFilter with a synthetic payload that maps
        //      form fields → the shape it expects. Cheap: we already have
        //      the 7-layer defense in production.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $ipHash = $this->hashIp($ip);
        $synthetic = $this->buildSyntheticSpamPayload($fields);

        $verdict = CommentSpamFilter::evaluate($synthetic, $ipHash, [
            'max_urls'             => 2,
            'spam_keywords'        => [],
            'math_captcha_enabled' => false, // forms-specific captcha can be added per-form later
        ]);
        if ($verdict['verdict'] === CommentSpamFilter::SOFT_REJECT) {
            // Drop silently with a generic success message — bots get no
            // feedback they can tune against.
            return $this->ok($form->success_message ?: '¡Gracias!');
        }
        if ($verdict['verdict'] === CommentSpamFilter::HARD_REJECT) {
            return $this->fail('Revisa el formulario y vuelve a intentar.');
        }
        $spamReason = $verdict['verdict'] === CommentSpamFilter::AUTO_SPAM
            ? (string) $verdict['reason'] : null;

        // 6. Per-field validation.
        $clean = [];
        $errors = [];
        foreach ($fields as $f) {
            if (($f->field_type ?? '') === 'static_text') {
                continue;
            }
            $raw = $_POST['fields'][$f->field_key] ?? null;
            $check = FormFieldRules::validate((array) $f, $raw);
            if (!$check['ok']) {
                $errors[] = $check['error'];
                continue;
            }
            $clean[$f->field_key] = $check['value'];
        }
        if ($errors) return $this->fail(implode(' · ', $errors));

        // 7. Persist before email so DB failure short-circuits delivery.
        $submissionKey = preg_match('/^[a-f0-9]{48}$/', (string) ($_POST['submission_token'] ?? '')) ? (string) $_POST['submission_token'] : bin2hex(random_bytes(24));
        $previous = $this->forms->findSubmissionByKey((int) $form->id, $submissionKey);
        if ($previous) return $this->ok($form->success_message ?: '¡Gracias! Recibimos tu mensaje.');
        try {
            $submissionId = $this->forms->createSubmission(
                (int) $form->id,
                $clean,
                $ipHash,
                !empty($form->email_notify) && empty($spamReason) ? 'pending' : 'skipped',
                $spamReason,
                $submissionKey
            );
        } catch (\Throwable $e) {
            // A concurrent retry may win the unique submission_key insert.
            // Treat that race as idempotent success instead of showing a
            // false persistence error to the visitor.
            if ($this->forms->findSubmissionByKey((int) $form->id, $submissionKey)) {
                return $this->ok($form->success_message ?: '¡Gracias! Recibimos tu mensaje.');
            }
            error_log('[forms] persist failed: ' . $e->getMessage());
            return $this->fail('No pudimos guardar tu mensaje. Inténtalo en unos minutos.');
        }

        // 8. Email notify — only if NOT flagged as spam.
        if (!empty($form->email_notify) && !$spamReason) {
            try {
                (new \App\Services\FormDeliveryService())->deliver($submissionId);
            } catch (\Throwable $e) {
                error_log('[forms] delivery could not be confirmed for #' . $submissionId . ': ' . $e->getMessage());
            }
        }

        try {
            \App\Core\Apps\HookManager::instance()->doAction('form.submitted', $submissionId, $form, $clean, !empty($spamReason));
        } catch (\Throwable $e) {
            error_log('[apps] hook form.submitted failed: ' . $e->getMessage());
        }

        return $this->ok($form->success_message ?: '¡Gracias! Recibimos tu mensaje.');
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    private function buildSyntheticSpamPayload(array $fields): array
    {
        $name = ''; $email = ''; $content = '';
        foreach ($fields as $f) {
            $key = $f->field_key;
            $val = trim((string) ($_POST['fields'][$key] ?? ''));
            if ($val === '') continue;
            $type = $f->field_type;
            if ($email === '' && $type === 'email')                  $email = $val;
            elseif ($name === '' && in_array($type, ['text'], true)) $name  = $val;
            if (in_array($type, ['text', 'textarea'], true))         $content .= ' ' . $val;
        }
        // CommentSpamFilter requires non-empty name/email/content. If the
        // form has no email field, synthesize one from the IP-derived hash
        // so the filter passes its presence checks without leaking PII.
        if ($email === '')   $email   = 'anon-' . substr(sha1((string) ($_SERVER['REMOTE_ADDR'] ?? 'x')), 0, 10) . '@forms.local';
        if ($name === '')    $name    = 'anon';
        if (trim($content) === '') $content = '(submission)';

        return [
            'author_name'  => $name,
            'author_email' => $email,
            'content'      => trim($content),
            'website'      => (string) ($_POST['website']     ?? ''),  // honeypot
            'form_t'       => (int)    ($_POST['form_t']      ?? 0),
            'captcha_ans'  => (string) ($_POST['captcha_ans'] ?? ''),
        ];
    }

    private function hashIp(string $ip): string
    {
        return hash('sha256', $ip . '|' . \App\Core\Crypto::keySecret());
    }

    private function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return $xrw === 'XMLHttpRequest' || strpos($accept, 'application/json') !== false;
    }

    private function ok(string $msg): array
    {
        return ['ok' => true, 'message' => $msg];
    }

    private function fail(string $msg): array
    {
        return ['ok' => false, 'message' => $msg];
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
