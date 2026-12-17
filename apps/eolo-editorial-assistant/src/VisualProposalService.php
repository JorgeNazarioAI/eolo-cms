<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Database;
use App\Core\SectionSchema;
use App\Models\MediaModel;
use App\Services\DesignSystemWorkflow;
use App\Services\PageRevisionService;
use DomainException;
use PDO;

final class VisualProposalService
{
    public function __construct(
        private readonly VisualProposalProviderInterface $provider = new MockVisualProposalProvider(),
        private readonly ?PDO $pdo = null,
        private readonly ?VisualProposalStore $store = null,
        private readonly ?VisualLogoPaletteExtractor $logoExtractor = null,
        private readonly ?VisualProposalQuota $quota = null,
    ) {}

    public function generate(array $input, int $userId): int
    {
        $request = VisualProposalRequest::fromArray($input);
        $pdo = $this->connection();
        $quota = $this->quota ?? new VisualProposalQuota($this->pdo);
        $requestNonce = is_string($input['request_nonce'] ?? null) ? $input['request_nonce'] : '';
        $reservation = $quota->reserve($userId, $request->inputLength(), count($request->pageIds), $requestNonce);

        try {
            $pages = $this->selectedPages($request->pageIds, $pdo);
            $targets = $this->buildTargets($request->pageIds, $request->sectionTypes, $pages);
            $mediaRows = $this->selectedMedia($request->mediaIds);
            $logoPalette = [];
            $warnings = [];
            if ($request->logoMediaId !== null) {
                if (!isset($mediaRows[$request->logoMediaId])) throw new DomainException('El logo no está en la lista de medios autorizados.');
                try {
                    $logoPalette = ($this->logoExtractor ?? new VisualLogoPaletteExtractor())->extract($request->logoMediaId);
                } catch (\Throwable $error) {
                    $warnings[] = 'No se pudo extraer la paleta del logo localmente: ' . $error->getMessage();
                }
            }

            $workflow = new DesignSystemWorkflow();
            $baseSnapshot = $workflow->currentSnapshot();
            $state = $workflow->state();
            $draftVersion = (string) ($state['draft']['version'] ?? '');
            $context = $request->providerContext();
            $mediaTokens = [];
            $context['available_media'] = [];
            foreach ($mediaRows as $mediaId => $row) {
                if ($request->logoMediaId === (int) $mediaId) continue;
                $token = 'media_' . bin2hex(random_bytes(8));
                $mediaTokens[$token] = (int) $mediaId;
                $context['available_media'][] = [
                    'token' => $token,
                    'title' => trim(strip_tags((string) ($row->title ?? ''))) ?: 'Imagen seleccionada',
                    'alt' => trim(strip_tags((string) ($row->alt ?? ''))),
                    'mime' => (string) ($row->mime ?? ''),
                ];
            }
            $providerTargets = $this->providerTargets($targets);
            $startedAt = microtime(true);
            $raw = $this->provider->propose($context, $providerTargets, $logoPalette);
            $generationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $validated = (new VisualProposalValidator())->validateProviderOutput($raw, $baseSnapshot, $targets, $mediaTokens);
            $proposal = [
                'proposal_schema' => 1,
                'provider' => $this->provider->name(),
                'model' => $this->provider->model(),
                'estimated_cost_usd' => max(0.0, $this->provider->estimateCost($context)),
                'generation_ms' => max(0, $generationMs),
                'generated_at' => gmdate('c'),
                'brand_live_version' => DesignSystemWorkflow::version($baseSnapshot),
                'brand_draft_version' => $draftVersion,
                'logo_media_id' => $request->logoMediaId,
                'selected_media_ids' => $request->mediaIds,
                'identity_variants' => $validated['identity_variants'],
                'section_operations' => $validated['section_operations'],
                'warnings' => array_values(array_unique($warnings)),
                'preview_widths' => [390, 768, 1440],
            ];
            $outputChars = mb_strlen(json_encode($proposal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $pdo->beginTransaction();
            try {
                $quota->assertPending($reservation, $userId);
                $id = ($this->store ?? new VisualProposalStore($this->pdo))->createProposal($userId, $proposal, $reservation);
                $quota->complete($reservation, $userId, $outputChars);
                $pdo->commit();
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
            return $id;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $quota->fail($reservation, $userId);
            throw $error;
        }
    }

    public function stageIdentity(int $proposalId, int $userId, array $selections): array
    {
        $store = $this->store ?? new VisualProposalStore($this->pdo);
        $proposal = $store->claimProposalAction($proposalId, $userId, 'identity');
        try {
            if (($proposal['proposal_schema'] ?? null) !== 1 || !is_array($proposal['identity_variants'] ?? null)) {
                throw new DomainException('La propuesta de identidad ya no cumple su contrato.');
            }
            if (!$selections || count($selections) > 80) throw new DomainException('Elige al menos un token visual para guardar.');
            $variantMap = [];
            foreach ($proposal['identity_variants'] as $variant) $variantMap[$variant['id']] = $variant;
            $changes = [];
            foreach ($selections as $path => $choice) {
                if (!is_string($path) || !is_string($choice) || substr_count($choice, '|') !== 1) throw new DomainException('Una selección de token no es válida.');
                [$variantId, $chosenPath] = explode('|', $choice, 2);
                if ($chosenPath !== $path || !isset($variantMap[$variantId]['changes'][$path]) || isset($changes[$path])) {
                    throw new DomainException('Una selección no coincide con las alternativas mostradas.');
                }
                $changes[$path] = $variantMap[$variantId]['changes'][$path];
            }
            $workflow = new DesignSystemWorkflow();
            $state = $workflow->state();
            $live = $workflow->currentSnapshot();
            if (!hash_equals((string) ($proposal['brand_live_version'] ?? ''), DesignSystemWorkflow::version($live))
                || !hash_equals((string) ($proposal['brand_draft_version'] ?? ''), (string) ($state['draft']['version'] ?? ''))) {
                throw new DomainException('La identidad visual cambió desde que se generó la propuesta. Vuelve a revisarla.');
            }
            $base = is_array($state['draft']['proposal'] ?? null) ? $state['draft']['proposal'] : $live;
            foreach ($changes as $path => $value) {
                [$group, $key] = explode('.', $path, 2);
                if (!isset($base[$group]) || !is_array($base[$group]) || !array_key_exists($key, $base[$group])) {
                    throw new DomainException('El token visual seleccionado ya no existe.');
                }
                $base[$group][$key] = $value;
            }
            $colors = \App\Core\BrandingPresenter::sanitize($base['brand_colors'] ?? []);
            foreach ([['text_body', 'bg_body'], ['text_heading', 'bg_section'], ['btn_primary_text', 'btn_primary_bg'], ['link', 'bg_body']] as [$foreground, $background]) {
                if (\App\Core\BrandingPresenter::contrast($colors[$foreground], $colors[$background]) < 4.5) {
                    throw new DomainException('La combinación final de ' . $foreground . ' y ' . $background . ' no alcanza contraste AA 4.5:1. Elige otro token o conserva el valor anterior.');
                }
            }
            if (array_key_exists('brand_colors.primary', $changes)
                && \App\Core\BrandingPresenter::contrast('#FFFFFF', $colors['primary']) < 4.5) {
                throw new DomainException('El texto de cabecera sobre el color primario no alcanza contraste AA 4.5:1. Elige otro color o conserva el valor anterior.');
            }
            $result = $workflow->saveDraft(
                $base,
                (string) $proposal['brand_live_version'],
                (string) $proposal['brand_draft_version'],
                $userId,
                fn () => $store->finishProposalActionInCurrentTransaction($proposalId, $userId, 'identity')
            );
            if (empty($result['ok'])) throw new DomainException('Hay otro borrador de identidad en edición. Conserva los cambios y vuelve a generar la propuesta.');
            return ['ok' => true, 'draft_version' => $result['draft']['version'], 'accepted_tokens' => array_keys($changes)];
        } catch (\Throwable $error) {
            $store->finishProposalAction($proposalId, $userId, 'identity', false);
            throw $error;
        }
    }

    public function applySections(int $proposalId, int $userId, array $operationIds, array $edits = [], array $settingsEdits = []): array
    {
        $store = $this->store ?? new VisualProposalStore($this->pdo);
        $proposal = $store->claimProposalAction($proposalId, $userId, 'sections');
        try {
            if (($proposal['proposal_schema'] ?? null) !== 1 || !is_array($proposal['section_operations'] ?? null)) {
                throw new DomainException('La propuesta de secciones ya no cumple su contrato.');
            }
            $selected = array_values(array_unique(array_filter($operationIds, 'is_string')));
            if (!$selected || count($selected) > 9) throw new DomainException('Acepta entre una y nueve operaciones de sección.');
            $available = [];
            foreach ($proposal['section_operations'] as $operation) {
                if (is_array($operation) && is_string($operation['id'] ?? null)) $available[$operation['id']] = $operation;
            }
            $operations = [];
            foreach ($selected as $selectedId) {
                if (!isset($available[$selectedId])) continue;
                $operation = $available[$selectedId];
                $edit = $edits[$operation['id']] ?? [];
                if (!is_array($edit) || array_diff(array_keys($edit), array_keys($operation['after_content']))) {
                    throw new DomainException('La edición contiene campos que no pertenecen a la operación.');
                }
                $mediaFields = (array) (SectionSchema::definition((string) $operation['type'])['contract']['proposal_media_fields'] ?? []);
                $authorizedMediaIds = array_map('intval', (array) ($proposal['selected_media_ids'] ?? []));
                $authorizedMediaIds = array_values(array_filter($authorizedMediaIds, static fn (int $id): bool => $id !== (int) ($proposal['logo_media_id'] ?? 0)));
                foreach ($edit as $field => $value) {
                    if (in_array($field, $mediaFields, true)) {
                        if ($value === '__KEEP__') {
                            unset($operation['after_content'][$field]);
                            continue;
                        }
                        if ($value === '') {
                            $operation['after_content'][$field] = null;
                            continue;
                        }
                        $mediaId = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($mediaId === false || !in_array((int) $mediaId, $authorizedMediaIds, true)) {
                            throw new DomainException('Selecciona una imagen incluida en los medios autorizados.');
                        }
                        $this->selectedMedia([(int) $mediaId]);
                        $operation['after_content'][$field] = (int) $mediaId;
                        continue;
                    }
                    if (!is_string($value) || mb_strlen($value) > 5000) throw new DomainException('El texto editado supera el límite permitido.');
                    $operation['after_content'][$field] = $value;
                }
                foreach ($operation['after_content'] as $field => $value) {
                    if (!in_array($field, $mediaFields, true) || $value === null) continue;
                    $mediaId = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($mediaId === false || !in_array((int) $mediaId, $authorizedMediaIds, true)) {
                        throw new DomainException('Una imagen de la propuesta no pertenece a la selección autorizada.');
                    }
                    $this->selectedMedia([(int) $mediaId]);
                }
                $settings = $settingsEdits[$operation['id']] ?? [];
                if (!is_array($settings) || array_diff(array_keys($settings), array_keys($operation['after_settings']))) {
                    throw new DomainException('La edición contiene ajustes que no pertenecen a la operación.');
                }
                foreach ($settings as $field => $value) {
                    if (!is_scalar($value) || is_string($value) && mb_strlen($value) > 80) {
                        throw new DomainException('Un ajuste de diseño no tiene un valor válido.');
                    }
                    if (is_int($operation['after_settings'][$field] ?? null)) {
                        $number = filter_var($value, FILTER_VALIDATE_INT);
                        if ($number === false) throw new DomainException('Un ajuste de diseño debe ser un número entero.');
                        $value = $number;
                    } elseif (is_float($operation['after_settings'][$field] ?? null)) {
                        if (!is_numeric($value)) throw new DomainException('Un ajuste de diseño debe ser numérico.');
                        $value = (float) $value;
                    } else {
                        $value = (string) $value;
                    }
                    $operation['after_settings'][$field] = $value;
                }
                (new VisualProposalValidator())->validateOperation($operation);
                $operations[] = $operation;
            }
            if (count($operations) !== count($selected)) throw new DomainException('Selecciona operaciones que pertenezcan a esta propuesta.');

            $batch = new VisualSectionBatchService($this->pdo, $store);
            $result = $batch->apply($operations, $userId, $proposalId);
            return $result;
        } catch (\Throwable $error) {
            $store->finishProposalAction($proposalId, $userId, 'sections', false);
            throw $error;
        }
    }

    public function restoreBatch(int $batchId, int $userId): array
    {
        $store = $this->store ?? new VisualProposalStore($this->pdo);
        $batch = $store->claimBatchForRestore($batchId, $userId);
        try {
            $result = (new VisualSectionBatchService($this->pdo, $store))->restore($batch, $userId, $batchId);
            return $result;
        } catch (\Throwable $error) {
            $store->finishBatchRestore($batchId, $userId, false);
            throw $error;
        }
    }

    public function readProposal(int $proposalId, int $userId): ?array
    {
        return ($this->store ?? new VisualProposalStore($this->pdo))->proposal($proposalId, $userId);
    }

    public function readBatch(int $batchId, int $userId): ?array
    {
        return ($this->store ?? new VisualProposalStore($this->pdo))->batch($batchId, $userId);
    }

    private function selectedPages(array $ids, PDO $pdo): array
    {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $statement = $pdo->prepare("SELECT id,title,edit_version FROM pages WHERE id IN ($marks) AND deleted_at IS NULL");
        $statement->execute($ids);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $row) $map[(int) $row['id']] = $row;
        if (count($map) !== count($ids)) throw new DomainException('Una de las páginas seleccionadas ya no está disponible.');
        return $map;
    }

    private function buildTargets(array $ids, array $sectionTypes, array $pages): array
    {
        $revisions = new PageRevisionService();
        $targets = [];
        foreach ($ids as $pageId) {
            $page = $pages[$pageId];
            $draft = $revisions->working($pageId);
            $candidates = [];
            foreach ($draft['sections'] ?? [] as $section) {
                if (!empty($section['deleted_at']) || !empty($section['reusable_id'])) continue;
                $type = (string) ($section['type'] ?? '');
                if (!SectionSchema::isOffered($type)) continue;
                $definition = SectionSchema::definition($type);
                $fields = array_slice((array) ($definition['contract']['proposal_text_fields'] ?? []), 0, 5);
                if (!$fields || isset($candidates[$type])) continue;
                $content = json_decode((string) ($section['content_json'] ?? '{}'), true);
                $settings = json_decode((string) ($section['settings_json'] ?? '{}'), true);
                $content = is_array($content) ? $content : [];
                $settings = is_array($settings) ? $settings : [];
                $candidateFields = array_merge($fields, (array) ($definition['contract']['proposal_media_fields'] ?? []));
                $candidates[$type] = [
                    'type' => $type,
                    'section_id' => (int) $section['id'],
                    'schema_version' => (int) ($definition['contract']['schema_version'] ?? 1),
                    'fields' => $fields,
                    'before_content' => array_intersect_key($content, array_flip($candidateFields)),
                    'before_settings' => array_intersect_key($settings, array_flip($definition['contract']['proposal_settings_fields'] ?? [])),
                ];
            }
            foreach ($sectionTypes as $type) {
                $definition = SectionSchema::definition($type);
                if (!$definition) throw new DomainException('El tipo de sección seleccionado ya no está registrado.');
                $fields = array_slice((array) ($definition['contract']['proposal_text_fields'] ?? []), 0, 5);
                if (!$fields) throw new DomainException('El tipo de sección seleccionado no admite propuestas.');
                $targets[] = [
                    'target_key' => bin2hex(random_bytes(16)),
                    'id' => (int) $pageId,
                    'title' => trim(strip_tags((string) ($page['title'] ?? ''))),
                    'version' => $revisions->version($pageId),
                    'type' => $type,
                    'schema_version' => (int) ($definition['contract']['schema_version'] ?? 1),
                    'fields' => $fields,
                    'media_fields' => array_values((array) ($definition['contract']['proposal_media_fields'] ?? [])),
                    'candidate' => $candidates[$type] ?? null,
                ];
            }
        }
        return $targets;
    }

    /** Keep page IDs, versions and previous content on the server. */
    private function providerTargets(array $targets): array
    {
        return array_map(static fn (array $target): array => [
            'target_key' => (string) $target['target_key'],
            'title' => (string) $target['title'],
            'type' => (string) $target['type'],
            'schema_version' => (int) ($target['candidate']['schema_version'] ?? $target['schema_version'] ?? 1),
            'fields' => array_values((array) ($target['candidate']['fields'] ?? $target['fields'] ?? [])),
            'media_fields' => array_values((array) ($target['media_fields'] ?? [])),
            'existing' => is_array($target['candidate'] ?? null),
        ], $targets);
    }

    private function selectedMedia(array $ids): array
    {
        if (!$ids) return [];
        $rows = (new MediaModel())->findByIds($ids);
        $map = [];
        foreach ($rows as $id => $row) {
            if (empty($row->deleted_at) && ($row->kind ?? '') === 'image') $map[(int) $id] = $row;
        }
        if (count($map) !== count($ids)) throw new DomainException('Todos los medios deben ser imágenes activas de la biblioteca.');
        return $map;
    }

    private function connection(): PDO { return $this->pdo ?? Database::getInstance()->getPdo(); }
}
