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
use App\Core\Crypto;
use App\Core\Security;
use App\Core\CommentSpamFilter;
use App\Core\LanguageService;
use App\Models\FormModel;
use App\Services\FormFieldRules;
use App\Services\HeadlessFormGrant;

/**
 * Public endpoint that receives dynamic-form submissions.
 *
 * Routes:
 *   GET  /form/:slug           — render a standalone landing page for the form
 *   POST /form/:slug/submit    — process a submission (form action)
 *   GET  /api/forms/:slug/token  — short-lived grant for an allowed browser origin
 *   POST /api/forms/:slug/submit — JSON submission with a grant
 *
 * Security pipeline (per submission):
 *   1. Session CSRF for web submissions or an origin-bound grant for headless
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
            $this->twig('errors/404', $this->frontendLayoutData(['title' => LanguageService::translate('form_missing')]));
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
        $result = $this->webSubmission($slug);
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

    public function apiToken(string $slug): void
    {
        $origin = $this->allowApiOrigin($slug, 'GET');
        if ($origin === null) {
            return;
        }
        $form = $this->forms->findBySlug($slug);
        if (!$form) {
            $this->apiResponse($this->fail(LanguageService::translate('form_missing')), 404);
            return;
        }

        $ipHash = $this->hashIp((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if (!Security::checkRateLimit('headless_grant_' . $form->id . '_' . $ipHash, 20, 600, false)) {
            $this->apiResponse($this->fail(LanguageService::translate('form_retry_later')), 429);
            return;
        }

        $this->apiResponse([
            'ok' => true,
            'token' => HeadlessFormGrant::issue((int) $form->id, $origin, Crypto::keySecret(), self::nowMs()),
            'expires_in' => HeadlessFormGrant::TTL_SECONDS,
        ]);
    }

    public function apiSubmit(string $slug): void
    {
        $mediaType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $canonical = parse_url(URLROOT);
        $siteOrigin = isset($canonical['scheme'], $canonical['host'])
            ? $canonical['scheme'] . '://' . $canonical['host'] . (isset($canonical['port']) ? ':' . $canonical['port'] : '')
            : '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $mediaType !== 'application/json'
            && ($origin === '' || $origin === $siteOrigin)) {
            header('Vary: Origin', false);
            $this->apiResponse($this->webSubmission($slug));
            return;
        }

        $origin = $this->allowApiOrigin($slug, 'POST');
        if ($origin === null) {
            return;
        }
        if ($mediaType !== 'application/json') {
            $this->apiResponse($this->fail(LanguageService::translate('form_api_json_required')), 415);
            return;
        }

        $raw = file_get_contents('php://input', false, null, 0, HeadlessFormGrant::MAX_BODY_BYTES + 1);
        if ($raw === false || strlen($raw) > HeadlessFormGrant::MAX_BODY_BYTES) {
            $this->apiResponse($this->fail(LanguageService::translate('form_api_payload_too_large')), 413);
            return;
        }
        $payload = json_decode($raw, true, 8);
        $fields = $payload['fields'] ?? null;
        if (!is_array($fields) || !is_string($payload['token'] ?? null)
            || !is_string($payload['website'] ?? '') || count($fields) > 100) {
            $this->apiResponse($this->fail(LanguageService::translate('form_api_payload_invalid')), 400);
            return;
        }
        foreach ($fields as $value) {
            if (!is_scalar($value) && $value !== null
                && (!is_array($value) || !array_is_list($value) || count(array_filter($value, 'is_scalar')) !== count($value))) {
                $this->apiResponse($this->fail(LanguageService::translate('form_api_field_invalid')), 400);
                return;
            }
        }

        $form = $this->forms->findBySlug($slug);
        $grant = $form ? HeadlessFormGrant::verify($payload['token'], (int) $form->id, $origin, Crypto::keySecret(), self::nowMs()) : null;
        if ($grant === null) {
            $this->apiResponse($this->fail(LanguageService::translate('form_api_grant_expired')), 403);
            return;
        }
        $result = $this->process($form, $grant + ['fields' => $fields, 'website' => $payload['website'] ?? '']);
        $this->apiResponse($result, $result['ok'] ? 200 : 422);
    }

    private function allowApiOrigin(string $slug, string $method): ?string
    {
        header('Vary: Origin, Access-Control-Request-Method, Access-Control-Request-Headers', false);
        header('Cache-Control: no-store');
        $origins = defined('CMS_HEADLESS_FORM_ORIGINS') ? CMS_HEADLESS_FORM_ORIGINS : [];
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if (!HeadlessFormGrant::allowsOrigin($origins, $slug, $origin)) {
            $this->apiResponse($this->fail(LanguageService::translate('form_api_origin_denied')), 403);
            return null;
        }

        header('Access-Control-Allow-Origin: ' . $origin);
        $request = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($request === 'OPTIONS') {
            if (!HeadlessFormGrant::allowsPreflight(
                $method, (string) ($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] ?? ''),
                (string) ($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? ''),
            )) {
                $this->apiResponse($this->fail(LanguageService::translate('form_api_preflight_denied')), 403);
                return null;
            }
            header('Access-Control-Allow-Methods: ' . $method);
            header('Access-Control-Allow-Headers: Content-Type');
            http_response_code(204);
            return null;
        }
        if ($request !== $method) {
            header('Allow: ' . $method . ', OPTIONS');
            $this->apiResponse($this->fail(LanguageService::translate('form_method')), 405);
            return null;
        }
        return $origin;
    }

    private function apiResponse(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private function webSubmission(string $slug): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return $this->fail(LanguageService::translate('form_method'));
        }
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? '')) {
            return $this->fail(LanguageService::translate('form_session_expired'));
        }
        $form = $this->forms->findBySlug($slug);
        return $form ? $this->process($form, $_POST) : $this->fail(LanguageService::translate('form_missing'));
    }

    private function process(object $form, array $payload): array
    {
        $providedKey = $payload['submission_token'] ?? '';
        $submissionKey = is_string($providedKey) && preg_match('/^[a-f0-9]{48}$/D', $providedKey)
            ? $providedKey : bin2hex(random_bytes(24));
        if ($this->forms->findSubmissionByKey((int) $form->id, $submissionKey)) {
            return $this->ok($form->success_message ?: LanguageService::translate('form_received'));
        }

        $fields = $this->forms->listFields((int) $form->id);
        if (!$fields) return $this->fail(LanguageService::translate('form_fields_missing'));

        // 2-5. Reuse CommentSpamFilter with a synthetic payload that maps
        //      form fields → the shape it expects. Cheap: we already have
        //      the 7-layer defense in production.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $ipHash = $this->hashIp($ip);
        $synthetic = $this->buildSyntheticSpamPayload($fields, $payload);

        $verdict = CommentSpamFilter::evaluate($synthetic, hash('sha256', $form->id . '|' . $ipHash), [
            'max_urls'             => 2,
            'spam_keywords'        => [],
            'math_captcha_enabled' => false, // forms-specific captcha can be added per-form later
        ]);
        if ($verdict['verdict'] === CommentSpamFilter::SOFT_REJECT) {
            // Drop silently with a generic success message — bots get no
            // feedback they can tune against.
            return $this->ok($form->success_message ?: LanguageService::translate('form_received'));
        }
        if ($verdict['verdict'] === CommentSpamFilter::HARD_REJECT) {
            return $this->fail(LanguageService::translate('form_check_data'));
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
            $raw = $payload['fields'][$f->field_key] ?? null;
            $check = FormFieldRules::validate((array) $f, $raw);
            if (!$check['ok']) {
                $errors[] = $check['error'];
                continue;
            }
            $clean[$f->field_key] = $check['value'];
        }
        if ($errors) return $this->fail(implode(' · ', $errors));

        // 7. Persist before email so DB failure short-circuits delivery.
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
                return $this->ok($form->success_message ?: LanguageService::translate('form_received'));
            }
            error_log('[forms] persist failed: ' . $e->getMessage());
            return $this->fail(LanguageService::translate('form_save_failed'));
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

        return $this->ok($form->success_message ?: LanguageService::translate('form_received'));
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    private function buildSyntheticSpamPayload(array $fields, array $payload): array
    {
        $name = ''; $email = ''; $content = '';
        foreach ($fields as $f) {
            $key = $f->field_key;
            $value = $payload['fields'][$key] ?? '';
            $val = is_scalar($value) ? trim((string) $value) : '';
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
            'website'      => (string) ($payload['website']     ?? ''),  // honeypot
            'form_t'       => (int)    ($payload['form_t']      ?? 0),
            'captcha_ans'  => (string) ($payload['captcha_ans'] ?? ''),
        ];
    }

    private function hashIp(string $ip): string
    {
        return hash('sha256', $ip . '|' . Crypto::keySecret());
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
