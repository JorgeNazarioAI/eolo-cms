<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\PageCompositionContract;
use App\Core\SectionSchema;
use App\Core\SlugValidator;
use App\Models\AppModel;
use App\Services\DesignSystemWorkflow;
use App\Services\PageCompositionService;
use App\Services\PageRevisionService;
use DomainException;
use PDO;
use PDOStatement;

/** Persistent, versioned and reversible site creation batches. */
final class GuidedSiteBatchService
{
    private PDO $pdo;
    private int $serviceStatements = 0;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getPdo();
    }

    public function catalog(string $language): array
    {
        return (new GuidedSiteRecipeCatalog())->catalog($language, $this->activeApps());
    }

    public function listForUser(int $userId, int $limit = 20): array
    {
        $statement = $this->run('SELECT batch_uuid,recipe_id,state,version,created_at,updated_at FROM editorial_guided_site_batches WHERE user_id=? ORDER BY updated_at DESC,id DESC LIMIT ' . max(1, min(50, $limit)), [$userId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** Return the missing tables without reading or writing any CMS content. */
    public function missingSchema(): array
    {
        $required = ['editorial_guided_site_batches', 'editorial_guided_site_operations'];
        return array_values(array_filter($required, fn (string $table): bool => !$this->hasTable($table)));
    }

    /** Save a private encrypted brief or update its current version. */
    public function saveBrief(int $userId, array $input, string $idempotencyKey, ?string $batchUuid = null, int $expectedVersion = 0): array
    {
        if ($userId < 1 || !preg_match('/\A[a-f0-9]{64}\z/iD', $idempotencyKey)) throw new DomainException('No se pudo verificar la clave de esta solicitud.');
        $brief = GuidedSiteContract::brief($input);
        $json = json_encode($brief, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($batchUuid === null || $batchUuid === '') {
            $this->pdo->beginTransaction();
            try {
                $prior = $this->run('SELECT * FROM editorial_guided_site_batches WHERE user_id=? AND idempotency_key=? FOR UPDATE', [$userId, strtolower($idempotencyKey)])->fetch(PDO::FETCH_ASSOC);
                if ($prior) {
                    $priorBrief = $this->decryptBrief((string) $prior['brief_cipher']);
                    $priorJson = json_encode($priorBrief, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (!hash_equals($priorJson, $json)) throw new DomainException('Esta clave ya se usó con otro encargo. Recarga el asistente antes de iniciar otro.');
                    $this->pdo->commit();
                    return $this->hydrate($prior);
                }
                $uuid = bin2hex(random_bytes(16));
                $this->run("INSERT INTO editorial_guided_site_batches (batch_uuid,user_id,idempotency_key,schema_version,state,version,brief_cipher) VALUES (?,?,?,?,'brief_saved',1,?)", [
                    $uuid, $userId, strtolower($idempotencyKey), GuidedSiteContract::SCHEMA_VERSION,
                    Crypto::encrypt($json),
                ]);
                $row = $this->row($uuid, $userId, true);
                $this->pdo->commit();
                return $this->hydrate($row);
            } catch (\Throwable $error) {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                throw $error;
            }
        }

        $this->assertUuid($batchUuid);
        $this->pdo->beginTransaction();
        try {
            $row = $this->row($batchUuid, $userId, true);
            if (!$row) throw new DomainException('No se encontró el encargo guardado.');
            if ((int) $row['version'] !== $expectedVersion) throw new DomainException('El encargo cambió en otra sesión. Recarga antes de guardar.');
            if (!in_array($row['state'], ['brief_saved', 'plan_ready'], true)) throw new DomainException('Este encargo ya se aplicó o se recuperó y no puede volver a editarse.');
            $this->run("UPDATE editorial_guided_site_batches SET brief_cipher=?,recipe_id=NULL,plan_json=NULL,state='brief_saved',identity_base_version=NULL,identity_draft_base_version=NULL,identity_draft_version=NULL,identity_state='proposal',version=version+1,error_code=NULL WHERE id=? AND version=?", [Crypto::encrypt($json), $row['id'], $expectedVersion]);
            $saved = $this->row($batchUuid, $userId, true);
            $this->pdo->commit();
            return $this->hydrate($saved);
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function createPlan(string $batchUuid, int $userId, string $recipeId, int $expectedVersion): array
    {
        $this->assertUuid($batchUuid);
        $this->pdo->beginTransaction();
        try {
            $row = $this->row($batchUuid, $userId, true);
            if (!$row) throw new DomainException('No se encontró el encargo guardado.');
            if ((int) $row['version'] !== $expectedVersion) throw new DomainException('El encargo cambió en otra sesión. Recarga antes de generar el mapa.');
            if ($row['state'] === 'plan_ready' && $row['recipe_id'] === $recipeId && is_string($row['plan_json'])) {
                $this->pdo->commit();
                return $this->hydrate($row);
            }
            if ($row['state'] !== 'brief_saved') throw new DomainException('Guarda primero el encargo para generar el mapa.');
            $brief = $this->decryptBrief((string) $row['brief_cipher']);
            $catalog = new GuidedSiteRecipeCatalog();
            $definition = $catalog->get($recipeId);
            if (!$definition || ($definition['sector'] ?? '') !== $brief['sector']) throw new DomainException('Elige una receta que corresponda al sector del encargo.');
            $activeApps = $this->activeApps();
            $plan = $catalog->buildPlan($recipeId, $brief, in_array('eolo-catalog', $activeApps, true));
            $plan = GuidedSiteContract::plan($plan);
            $identity = $this->identityProposal($brief);
            $plan['identity_variants'] = $identity['variants'];
            $plan['identity_base_version'] = $identity['live_version'];
            $plan['identity_draft_base_version'] = $identity['draft_version'];
            $plan['identity_can_stage'] = !$identity['has_existing_draft'];
            $this->decorateRoutes($plan['pages']);
            $this->run("UPDATE editorial_guided_site_batches SET recipe_id=?,plan_json=?,state='plan_ready',version=version+1,identity_base_version=?,identity_draft_base_version=?,error_code=NULL WHERE id=? AND version=?", [
                $recipeId,
                $this->encodeProtectedJson($plan),
                $identity['live_version'], $identity['draft_version'], $row['id'], $expectedVersion,
            ]);
            $saved = $this->row($batchUuid, $userId, true);
            $this->pdo->commit();
            return $this->hydrate($saved);
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Save manual map/content edits and preserve the trusted local recipe contract. */
    public function savePlan(string $batchUuid, int $userId, int $expectedVersion, array $submitted): array
    {
        $this->assertUuid($batchUuid);
        $this->pdo->beginTransaction();
        try {
            $row = $this->row($batchUuid, $userId, true);
            if (!$row || $row['state'] !== 'plan_ready') throw new DomainException('El mapa ya no se puede editar en este estado.');
            if ((int) $row['version'] !== $expectedVersion) throw new DomainException('El mapa cambió en otra sesión. Recarga antes de guardar.');
            $current = $this->decodeProtectedJson($row['plan_json']);
            if (!is_array($current)) throw new DomainException('El mapa guardado no se pudo descifrar.');
            $normalized = GuidedSiteContract::plan($submitted);
            $priorPages = [];
            foreach ($current['pages'] ?? [] as $priorPage) {
                if (!is_array($priorPage)) continue;
                $priorSections = [];
                foreach ($priorPage['sections'] ?? [] as $priorSection) {
                    if (is_array($priorSection) && is_string($priorSection['section_key'] ?? null)) {
                        $priorSections[$priorSection['section_key']] = $priorSection;
                    }
                }
                $priorPage['_section_map'] = $priorSections;
                if (is_string($priorPage['page_key'] ?? null)) $priorPages[$priorPage['page_key']] = $priorPage;
            }
            foreach ($normalized['pages'] as &$page) {
                $priorPage = $priorPages[$page['page_key']] ?? null;
                foreach ($page['sections'] as &$section) {
                    $prior = is_array($priorPage) ? ($priorPage['_section_map'][$section['section_key']] ?? null) : null;
                    $trustedOrigins = is_array($prior['origins'] ?? null) ? $prior['origins'] : [];
                    foreach ($section['content'] as $field => $value) {
                        if (is_array($prior) && array_key_exists($field, $prior['content'] ?? []) && $prior['content'][$field] === $value) {
                            if (isset($trustedOrigins[$field])) $section['origins'][$field] = $trustedOrigins[$field];
                            else unset($section['origins'][$field]);
                        } else {
                            $section['origins'][$field] = 'manual';
                        }
                    }
                }
                unset($section);
            }
            unset($page);
            $normalized['identity_variants'] = is_array($current['identity_variants'] ?? null) ? $current['identity_variants'] : [];
            $normalized['identity_base_version'] = (string) ($current['identity_base_version'] ?? '');
            $normalized['identity_draft_base_version'] = (string) ($current['identity_draft_base_version'] ?? '');
            $normalized['identity_can_stage'] = (bool) ($current['identity_can_stage'] ?? false);
            $normalized['warnings'] = is_array($current['warnings'] ?? null) ? $current['warnings'] : [];
            $this->decorateRoutes($normalized['pages']);
            $this->run('UPDATE editorial_guided_site_batches SET plan_json=?,version=version+1,error_code=NULL WHERE id=? AND version=?', [
                $this->encodeProtectedJson($normalized), $row['id'], $expectedVersion,
            ]);
            $saved = $this->row($batchUuid, $userId, true);
            $this->pdo->commit();
            return $this->hydrate($saved);
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Create only approved pages as drafts; repeat calls return the same batch result. */
    public function apply(string $batchUuid, int $userId, int $expectedVersion, bool $includeContactDetails, bool $stageIdentity): array
    {
        $this->assertUuid($batchUuid);
        $started = microtime(true);
        if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
        $memoryStart = memory_get_usage(false);
        $this->serviceStatements = 0;
        $this->pdo->beginTransaction();
        try {
            $row = $this->row($batchUuid, $userId, true);
            if (!$row) throw new DomainException('No se encontró el lote.');
            if ($row['state'] === 'applied') {
                $this->pdo->commit();
                return $this->hydrate($row);
            }
            if ($row['state'] !== 'plan_ready') throw new DomainException('El lote no está listo para crear borradores.');
            if ((int) $row['version'] !== $expectedVersion) throw new DomainException('El lote cambió en otra sesión. Recarga y revisa las diferencias.');
            $brief = $this->decryptBrief((string) $row['brief_cipher']);
            $storedPlan = $this->decodeProtectedJson($row['plan_json']);
            if (!is_array($storedPlan)) throw new DomainException('El mapa guardado no se pudo descifrar.');
            $plan = GuidedSiteContract::plan($storedPlan);
            $plan['identity_variants'] = is_array($storedPlan['identity_variants'] ?? null) ? $storedPlan['identity_variants'] : [];
            $plan['identity_base_version'] = (string) ($storedPlan['identity_base_version'] ?? '');
            $plan['identity_draft_base_version'] = (string) ($storedPlan['identity_draft_base_version'] ?? '');
            $plan['identity_can_stage'] = (bool) ($storedPlan['identity_can_stage'] ?? false);
            $approved = array_values(array_filter($plan['pages'], static fn (array $page): bool => !empty($page['approved'])));
            if (!$approved) throw new DomainException('Aprueba al menos una página del mapa.');
            $this->decorateRoutes($approved);
            foreach ($approved as $page) {
                if (empty($page['route_available'])) throw new DomainException('La ruta /' . $page['slug'] . ' ya está ocupada. Elige otra ruta antes de aplicar.');
            }
            $this->assertRequiredTables();
            $catalogActive = in_array('eolo-catalog', $this->activeApps(), true);
            if ($row['recipe_id'] === 'commerce-catalog' && $catalogActive) $this->assertCatalogTables();
            $catalogResources = [];
            $catalogPage = null;
            foreach ($approved as $page) if (in_array($page['page_key'], ['catalog', 'catálogo'], true)) $catalogPage = $page;
            if ($row['recipe_id'] === 'commerce-catalog' && $catalogActive && is_array($catalogPage)) {
                $catalogResources = $this->createCatalogDrafts((int) $row['id'], $batchUuid, $brief, (string) $catalogPage['slug']);
            }

            $identityVersion = null;
            if ($stageIdentity) {
                if (!$plan['identity_can_stage']) throw new DomainException('Ya existe un borrador de identidad. No se reemplazó; conserva el borrador actual o revísalo primero.');
                $identityVersion = $this->stageIdentityInCurrentTransaction($plan, $userId);
            }

            $pageResults = [];
            $navRows = [];
            $firstDraftMs = null;
            $sortPage = (int) ($this->run('SELECT COALESCE(MAX(sort_order),-1) FROM pages')->fetchColumn());
            $menuSort = (int) ($this->run('SELECT COALESCE(MAX(sort_order),-1) FROM nav_menus')->fetchColumn());
            foreach ($approved as $page) {
                $pageId = $this->insertDraftPage($page, ++$sortPage);
                $sections = $page['sections'];
                if ($includeContactDetails && $page['page_key'] === 'contact') {
                    $labels = match ($brief['language']) {
                        'en' => ['Email', 'Phone', 'Website', 'Location'],
                        'pt' => ['E-mail', 'Telefone', 'Site', 'Localização'],
                        default => ['Correo', 'Teléfono', 'Web', 'Ubicación'],
                    };
                    $contact = [];
                    foreach ([$brief['contact_email'], $brief['contact_phone'], $brief['contact_website'], $brief['location']] as $index => $value) {
                        if ($value !== '') $contact[] = $labels[$index] . ': ' . $value;
                    }
                    if ($contact) {
                        foreach ($sections as &$contactSection) {
                            if (($contactSection['type'] ?? '') !== 'contact_form') continue;
                            $contactSection['content']['subtitle'] = implode(' · ', $contact);
                            $contactSection['origins']['subtitle'] = 'brief';
                        }
                        unset($contactSection);
                    }
                }
                foreach ($sections as $index => $section) {
                    if (($section['type'] ?? '') === 'product_catalog' && !empty($catalogResources['products'])) {
                        $section['content']['source'] = 'manual';
                        $section['content']['product_refs'] = array_column($catalogResources['products'], 'uuid');
                    }
                    $this->insertDraftSection($pageId, $section, $index);
                }
                if (!(new PageRevisionService())->record($pageId, $userId, 'manual', false)) throw new \RuntimeException('No se pudo guardar la revisión inicial de un borrador.');
                if ($firstDraftMs === null) $firstDraftMs = max(0, (int) round((microtime(true) - $started) * 1000));
                $menuId = $this->insertInactiveMenu($page, $pageId, ++$menuSort);
                $this->operation((int) $row['id'], 'page_created', $page['page_key'], (string) $pageId, '1', [
                    'page_id' => $pageId, 'identity_hash' => $this->pageIdentityHash($page['title'], $page['slug']), 'edit_version' => 1,
                ]);
                $this->operation((int) $row['id'], 'menu_created', $page['page_key'], (string) $menuId, '1', [
                    'menu_id' => $menuId, 'page_id' => $pageId, 'identity_hash' => hash('sha256', mb_substr($page['title'], 0, 100) . "\0/" . $page['slug']),
                    'sort_order' => $menuSort, 'is_active' => 0,
                ]);
                $pageResults[] = [
                    'page_key' => $page['page_key'], 'page_id' => $pageId, 'title' => $page['title'],
                    'slug' => $page['slug'], 'status' => 'DRAFT', 'edit_version' => 1,
                    'menu_id' => $menuId,
                    'edit_url' => URLROOT . '/admin/pages/edit/' . $pageId,
                    'preview_url' => URLROOT . '/admin/pages/preview/' . $pageId,
                ];
                $navRows[] = ['page_key' => $page['page_key'], 'page_id' => $pageId, 'menu_id' => $menuId, 'url' => '/' . $page['slug'], 'active' => false];
            }

            $this->assertInternalLinks($navRows, $approved);

            $elapsedMs = max(0, (int) round((microtime(true) - $started) * 1000));
            $result = [
                'schema_version' => GuidedSiteContract::SCHEMA_VERSION,
                'batch_uuid' => $batchUuid,
                'state' => 'applied',
                'pages' => $pageResults,
                'navigation' => $navRows,
                'catalog' => $catalogResources,
                'identity_draft_version' => $identityVersion,
                'publication' => 'none',
                'metrics' => [
                    'time_to_first_draft_ms' => $firstDraftMs,
                    'batch_time_ms' => $elapsedMs,
                    'service_sql_statements' => $this->serviceStatements,
                    'service_sql_statement_scope' => 'GuidedSiteBatchService direct statements only; excludes statements executed inside CMS helper services.',
                    'additional_peak_memory_bytes' => max(0, memory_get_peak_usage(false) - $memoryStart),
                    'external_http_requests' => 0,
                    'estimated_cost_usd' => 0.0,
                ],
            ];
            $this->run("UPDATE editorial_guided_site_batches SET state='applied',version=version+1,result_json=?,identity_draft_version=?,identity_state=?,error_code=NULL WHERE id=? AND version=?", [
                $this->encodeProtectedJson($result),
                $identityVersion,
                $identityVersion ? 'staged' : 'proposal',
                $row['id'], $expectedVersion,
            ]);
            $this->pdo->commit();
            (new \App\Core\CacheService())->clearAll();
            return $this->read($batchUuid, $userId) ?? throw new \RuntimeException('No se pudo leer el lote aplicado.');
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            $this->markRetryable($batchUuid, $userId, $error);
            throw $error;
        }
    }

    /** Revert only unchanged resources created by this batch. */
    public function rollback(string $batchUuid, int $userId, int $expectedVersion): array
    {
        $this->assertUuid($batchUuid);
        $this->pdo->beginTransaction();
        try {
            $row = $this->row($batchUuid, $userId, true);
            if (!$row || $row['state'] !== 'applied') throw new DomainException('Solo se puede recuperar un lote aplicado.');
            if ((int) $row['version'] !== $expectedVersion) throw new DomainException('El lote cambió en otra sesión. Recarga antes de recuperar.');
            $ops = $this->run('SELECT * FROM editorial_guided_site_operations WHERE batch_id=? ORDER BY id FOR UPDATE', [(int) $row['id']])->fetchAll(PDO::FETCH_ASSOC);
            $pageIds = [];
            $productUuids = [];
            $categoryUuids = [];
            foreach ($ops as $op) {
                $after = json_decode((string) ($op['after_json'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
                switch ($op['operation_type']) {
                    case 'page_created':
                        $id = (int) ($after['page_id'] ?? 0);
                        $stmt = $this->run('SELECT id,slug,title,status,edit_version,deleted_at FROM pages WHERE id=? FOR UPDATE', [$id]);
                        $page = $stmt->fetch(PDO::FETCH_ASSOC);
                        if (!$page || (int) $page['edit_version'] !== (int) ($after['edit_version'] ?? 1)
                            || !hash_equals((string) ($after['identity_hash'] ?? ''), $this->pageIdentityHash((string) $page['title'], (string) $page['slug']))
                            || $page['status'] !== 'DRAFT' || $page['deleted_at'] !== null) {
                            throw new DomainException('Una página del lote se editó después de aplicarlo. No se revirtió ninguna página.');
                        }
                        $pageIds[] = $id;
                        break;
                    case 'menu_created':
                        $id = (int) ($after['menu_id'] ?? 0);
                        $menu = $this->run('SELECT id,label,url,sort_order,is_active,page_id,deleted_at FROM nav_menus WHERE id=? FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC);
                        if (!$menu || $menu['deleted_at'] !== null
                            || !hash_equals((string) ($after['identity_hash'] ?? ''), hash('sha256', (string) $menu['label'] . "\0" . (string) $menu['url']))
                            || (int) $menu['sort_order'] !== (int) ($after['sort_order'] ?? -1)
                            || (int) $menu['is_active'] !== 0 || (int) $menu['page_id'] !== (int) ($after['page_id'] ?? 0)) {
                            throw new DomainException('Un elemento de navegación del lote cambió después de aplicarlo. No se revirtió ninguna página.');
                        }
                        break;
                    case 'catalog_product_created':
                        $uuid = (string) ($after['uuid'] ?? '');
                        $product = $this->run('SELECT uuid,state,version,draft_json,public_json FROM app_catalog_products WHERE uuid=? FOR UPDATE', [$uuid])->fetch(PDO::FETCH_ASSOC);
                        if (!$product || $product['state'] !== 'draft' || (int) $product['version'] !== 1 || $product['public_json'] !== null
                            || !hash_equals((string) ($after['draft_hash'] ?? ''), hash('sha256', (string) $product['draft_json']))) {
                            throw new DomainException('Un producto del lote se editó o publicó. No se revirtió ninguna operación.');
                        }
                        $productUuids[] = $uuid;
                        break;
                    case 'catalog_category_created':
                        $categoryUuid = (string) ($after['uuid'] ?? '');
                        $category = $this->run('SELECT uuid,name FROM app_catalog_categories WHERE uuid=? FOR UPDATE', [$categoryUuid])->fetch(PDO::FETCH_ASSOC);
                        if (!$category || $category['name'] !== (string) ($after['name'] ?? '')) throw new DomainException('La categoría del lote cambió. No se revirtió ninguna operación.');
                        $categoryUuids[] = $categoryUuid;
                        break;
                }
            }
            foreach ($categoryUuids as $categoryUuid) {
                $outside = $this->run('SELECT COUNT(*) FROM app_catalog_products WHERE category_uuid=? AND uuid NOT IN (' . ($productUuids ? implode(',', array_fill(0, count($productUuids), '?')) : "''") . ')', array_merge([$categoryUuid], $productUuids))->fetchColumn();
                if ((int) $outside > 0) throw new DomainException('La categoría ahora tiene productos ajenos al lote. No se revirtió ninguna operación.');
            }
            $result = $this->decodeProtectedJson($row['result_json']);
            if (!is_array($result)) throw new DomainException('El resultado del lote no se pudo descifrar.');
            $identityVersion = (string) ($row['identity_draft_version'] ?? '');
            if ($identityVersion !== '') {
                $workflow = new DesignSystemWorkflow();
                $state = $workflow->state();
                if (!is_array($state['draft'] ?? null) || !hash_equals($identityVersion, (string) ($state['draft']['version'] ?? ''))) {
                    throw new DomainException('El borrador global de identidad cambió después del lote. No se revirtió ninguna operación.');
                }
                if (!$workflow->discardDraftInCurrentTransaction($identityVersion)) throw new DomainException('No se pudo comprobar la versión del borrador de identidad.');
            }
            foreach ($pageIds as $id) $this->run('UPDATE pages SET deleted_at=NOW() WHERE id=? AND edit_version=1 AND status=\'DRAFT\' AND deleted_at IS NULL', [$id]);
            foreach ($ops as $op) {
                if ($op['operation_type'] !== 'menu_created') continue;
                $after = json_decode((string) $op['after_json'], true, 512, JSON_THROW_ON_ERROR);
                $this->run('UPDATE nav_menus SET is_active=0,deleted_at=NOW() WHERE id=? AND is_active=0 AND deleted_at IS NULL', [(int) ($after['menu_id'] ?? 0)]);
            }
            foreach ($productUuids as $uuid) $this->run("DELETE FROM app_catalog_products WHERE uuid=? AND state='draft' AND version=1 AND public_json IS NULL", [$uuid]);
            foreach ($categoryUuids as $uuid) $this->run('DELETE FROM app_catalog_categories WHERE uuid=?', [$uuid]);
            $this->run("UPDATE editorial_guided_site_operations SET status='reverted' WHERE batch_id=? AND status='applied'", [(int) $row['id']]);
            $result['state'] = 'rolled_back';
            $result['identity_draft_version'] = null;
            $this->run("UPDATE editorial_guided_site_batches SET state='rolled_back',version=version+1,result_json=?,identity_draft_version=NULL,identity_state='reverted',error_code=NULL WHERE id=? AND version=?", [
                $this->encodeProtectedJson($result), $row['id'], $expectedVersion,
            ]);
            $this->pdo->commit();
            (new \App\Core\CacheService())->clearAll();
            return $this->read($batchUuid, $userId) ?? throw new \RuntimeException('No se pudo leer el lote recuperado.');
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function read(string $batchUuid, int $userId): ?array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/iD', $batchUuid)) return null;
        $row = $this->row($batchUuid, $userId);
        return $row ? $this->hydrate($row) : null;
    }

    private function hydrate(array $row): array
    {
        $row['version'] = (int) $row['version'];
        $row['brief'] = $this->decryptBrief((string) $row['brief_cipher']);
        $row['plan'] = is_string($row['plan_json']) ? $this->decodeProtectedJson($row['plan_json']) : null;
        $row['result'] = is_string($row['result_json']) ? $this->decodeProtectedJson($row['result_json']) : null;
        if (is_string($row['plan_json']) && !is_array($row['plan'])) throw new DomainException('No se pudo descifrar el mapa guardado. Comprueba la clave de esta instalación.');
        if (is_string($row['result_json']) && !is_array($row['result'])) throw new DomainException('No se pudo descifrar el resultado guardado. Comprueba la clave de esta instalación.');
        // The idempotency key is a random request token, not brief content. The
        // owner needs it to safely update a saved brief from the resume form.
        unset($row['brief_cipher'], $row['plan_json'], $row['result_json']);
        return $row;
    }

    private function identityProposal(array $brief): array
    {
        $workflow = new DesignSystemWorkflow();
        $live = $workflow->currentSnapshot();
        $state = $workflow->state();
        $raw = (new MockVisualProposalProvider())->propose([
            'language' => $brief['language'], 'sector' => $brief['sector'],
            'objective' => $brief['objective'], 'audience' => $brief['audience'],
        ], [], []);
        $validated = (new VisualProposalValidator())->validateProviderOutput($raw, $live, []);
        return [
            'variants' => $validated['identity_variants'],
            'live_version' => DesignSystemWorkflow::version($live),
            'draft_version' => (string) ($state['draft']['version'] ?? ''),
            'has_existing_draft' => is_array($state['draft'] ?? null),
        ];
    }

    private function stageIdentityInCurrentTransaction(array $plan, int $userId): string
    {
        $workflow = new DesignSystemWorkflow();
        $live = $workflow->currentSnapshot(true);
        if (!hash_equals((string) ($plan['identity_base_version'] ?? ''), DesignSystemWorkflow::version($live))) {
            throw new DomainException('La identidad visual cambió desde que se preparó el mapa. Vuelve a revisar la propuesta.');
        }
        $state = $workflow->state();
        $draftVersion = (string) ($state['draft']['version'] ?? '');
        if ($draftVersion !== '' || !hash_equals((string) ($plan['identity_draft_base_version'] ?? ''), $draftVersion)) {
            throw new DomainException('Hay un borrador de identidad previo o cambió desde que se preparó el mapa. Conserva ese borrador y revisa la propuesta manualmente.');
        }
        $choice = (string) ($plan['identity_variant'] ?? '');
        $variant = null;
        foreach ($plan['identity_variants'] ?? [] as $item) if (($item['id'] ?? '') === $choice) $variant = $item;
        if (!$variant || !is_array($variant['changes'] ?? null)) throw new DomainException('Selecciona una alternativa de identidad válida.');
        $proposal = $live;
        foreach ($variant['changes'] as $path => $value) {
            if (!is_string($path) || substr_count($path, '.') !== 1) throw new DomainException('La alternativa contiene un token visual inválido.');
            [$group, $key] = explode('.', $path, 2);
            if (!isset($proposal[$group]) || !is_array($proposal[$group]) || !array_key_exists($key, $proposal[$group])) throw new DomainException('La alternativa contiene un token visual que ya no existe.');
            $proposal[$group][$key] = $value;
        }
        $result = $workflow->saveDraftInCurrentTransaction(
            $proposal,
            (string) $plan['identity_base_version'],
            (string) $plan['identity_draft_base_version'],
            $userId,
        );
        if (empty($result['ok'])) throw new DomainException('La identidad visual cambió antes de guardar el borrador.');
        return (string) $result['draft']['version'];
    }

    private function insertDraftPage(array $page, int $sortOrder): int
    {
        $this->run("INSERT INTO pages (title,slug,status,layout,sort_order,meta_title,meta_desc,publish_at,unpublish_at) VALUES (?,?, 'DRAFT','default',?,'',NULL,NULL,NULL)", [$page['title'], $page['slug'], $sortOrder]);
        return (int) $this->pdo->lastInsertId();
    }

    private function insertDraftSection(int $pageId, array $section, int $sortOrder): void
    {
        [$content, $settings, $errors] = SectionSchema::validateEdit((string) $section['type'], (array) $section['content'], (array) $section['settings'], [], [], []);
        if ($errors) throw new DomainException('No se pudo validar una sección antes de guardarla.');
        $columns = 'page_id,type,sort_order,is_enabled,content_json,settings_json';
        $values = '?,?,?,?,?,?';
        if ($this->hasColumn('sections', 'parent_section_id') && $this->hasColumn('sections', 'parent_slot')) {
            $columns = 'page_id,parent_section_id,parent_slot,type,sort_order,is_enabled,content_json,settings_json';
            $values = '?,NULL,NULL,?,?,?,?,?';
        }
        $this->run("INSERT INTO sections ({$columns}) VALUES ({$values})", [
            $pageId, $section['type'], $sortOrder, 1,
            json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private function insertInactiveMenu(array $page, int $pageId, int $sortOrder): int
    {
        $this->run('INSERT INTO nav_menus (label,url,sort_order,is_active,parent_id,page_id,icon,target_blank) VALUES (?,?,?,0,NULL,?,NULL,0)', [
            mb_substr($page['title'], 0, 100), '/' . $page['slug'], $sortOrder, $pageId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function createCatalogDrafts(int $batchId, string $batchUuid, array $brief, string $catalogSlug): array
    {
        $categoryUuid = bin2hex(random_bytes(16));
        $categoryName = match ($brief['language']) {
            'en' => 'Test ' . substr($batchUuid, 0, 8),
            'pt' => 'Teste ' . substr($batchUuid, 0, 8),
            default => 'Ensayo ' . substr($batchUuid, 0, 8),
        };
        $this->run('INSERT INTO app_catalog_categories (uuid,name) VALUES (?,?)', [$categoryUuid, $categoryName]);
        $this->operation($batchId, 'catalog_category_created', 'catalog-category', $categoryUuid, '1', ['uuid' => $categoryUuid, 'name' => $categoryName]);
        $labels = $brief['services'] ?: ['[Producto ficticio de ensayo 1]', '[Producto ficticio de ensayo 2]', '[Producto ficticio de ensayo 3]'];
        $products = [];
        foreach (array_slice($labels, 0, 6) as $index => $label) {
            $uuid = bin2hex(random_bytes(16));
            $copy = match ($brief['language']) {
                'en' => ['[Fictional test product]', '[Draft for testing; complete and verify.]', '[Fictional test content. Add reviewed information before publishing.]'],
                'pt' => ['[Produto fictício de teste]', '[Rascunho de teste; complete e verifique.]', '[Conteúdo fictício de teste. Adicione informações revisadas antes de publicar.]'],
                default => ['[Producto ficticio de ensayo]', '[Borrador de ensayo; completar y verificar.]', '[Contenido ficticio de ensayo. Añade información real revisada antes de publicar.]'],
            };
            $data = [
                'title' => mb_substr(trim(strip_tags($label)), 0, 200) ?: $copy[0],
                'summary' => $copy[1],
                'description' => $copy[2],
                'features' => '', 'contact_label' => match ($brief['language']) {
                    'en' => 'Ask about this product',
                    'pt' => 'Consultar este produto',
                    default => 'Consultar este producto',
                },
                'category_uuid' => $categoryUuid, 'availability' => 'inquiry', 'price_mode' => 'inquiry',
                'currency' => 'PEN', 'amount' => null, 'contact_url' => '/' . $catalogSlug,
                'has_variants' => false, 'variants' => [], 'featured' => false, 'images' => [],
            ];
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->run("INSERT INTO app_catalog_products (uuid,title,category_uuid,state,featured,draft_json,public_json,version) VALUES (?,?,?,'draft',0,?,NULL,1)", [$uuid, $data['title'], $categoryUuid, $json]);
            $this->operation($batchId, 'catalog_product_created', 'catalog-product-' . ($index + 1), $uuid, '1', ['uuid' => $uuid, 'draft_hash' => hash('sha256', $json)]);
            $products[] = ['uuid' => $uuid, 'title' => $data['title'], 'state' => 'draft', 'price' => null, 'image' => null];
        }
        return ['category' => ['uuid' => $categoryUuid, 'name' => $categoryName], 'products' => $products, 'publication' => 'drafts_only'];
    }

    private function assertRequiredTables(): void
    {
        foreach (['pages', 'sections', 'nav_menus', 'page_revisions', 'editorial_guided_site_batches', 'editorial_guided_site_operations'] as $table) {
            if (!$this->hasTable($table)) throw new DomainException('Falta el esquema requerido para crear borradores (' . $table . '). Instala las migraciones en la base de ensayo.');
        }
        if (!$this->hasColumn('nav_menus', 'page_id') || !$this->hasColumn('nav_menus', 'deleted_at')) {
            throw new DomainException('La tabla de navegación necesita el esquema de páginas vinculadas y papelera antes de iniciar el lote.');
        }
    }

    private function assertCatalogTables(): void
    {
        foreach (['app_catalog_categories', 'app_catalog_products'] as $table) {
            if (!$this->hasTable($table)) throw new DomainException('La App Catálogo está activa pero sus tablas no están instaladas. No se creó ningún lote.');
        }
    }

    private function decorateRoutes(array &$pages): void
    {
        $validator = new SlugValidator();
        foreach ($pages as &$page) {
            $check = $validator->check((string) $page['slug'], 'page');
            $page['route_available'] = (bool) $check['available'];
            $page['route_reason'] = $check['reason'];
            $page['suggested_slugs'] = array_values((array) $check['suggested']);
        }
        unset($page);
    }

    private function assertInternalLinks(array $navigation, array $pages): void
    {
        $paths = array_fill_keys(array_column($navigation, 'url'), true);
        foreach ($pages as $page) {
            foreach ($page['sections'] as $section) {
                foreach (['url', 'href', 'link_url'] as $field) {
                    $value = $section['content'][$field] ?? '';
                    if (!is_string($value) || $value === '') continue;
                    if (str_starts_with($value, '/') && !isset($paths[$value])) throw new DomainException('Un enlace interno del plan no apunta a una página aprobada.');
                }
            }
        }
    }

    private function operation(int $batchId, string $type, string $target, string $resourceId, string $version, array $after): void
    {
        $uuid = substr(hash('sha256', $batchId . "\0" . $type . "\0" . $target), 0, 32);
        $this->run('INSERT INTO editorial_guided_site_operations (batch_id,operation_uuid,operation_type,target_key,resource_id,resource_version,status,after_json) VALUES (?,?,?,?,?,?,\'applied\',?)', [
            $batchId, $uuid, $type, $target, $resourceId, $version,
            json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private function encodeProtectedJson(array $value): string
    {
        return Crypto::encrypt(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function decodeProtectedJson(mixed $cipher): ?array
    {
        if (!is_string($cipher) || $cipher === '') return null;
        $plain = Crypto::decrypt($cipher);
        if (!is_string($plain)) return null;
        $value = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
        return is_array($value) ? $value : null;
    }

    private function pageIdentityHash(string $title, string $slug): string
    {
        return hash('sha256', $title . "\0" . $slug);
    }

    private function identityVariants(array $plan, string $id): array
    {
        foreach ($plan['identity_variants'] ?? [] as $variant) if (($variant['id'] ?? '') === $id) return $variant;
        throw new DomainException('La alternativa de identidad no pertenece a este plan.');
    }

    private function activeApps(): array
    {
        if (!$this->hasTable('apps')) return [];
        try {
            return array_values(array_map('strval', $this->run("SELECT slug FROM apps WHERE status='active'")->fetchAll(PDO::FETCH_COLUMN)));
        } catch (\Throwable) {
            return [];
        }
    }

    private function row(string $uuid, int $userId, bool $lock = false): ?array
    {
        $statement = $this->run('SELECT * FROM editorial_guided_site_batches WHERE batch_uuid=? AND user_id=?' . ($lock ? ' FOR UPDATE' : ''), [$uuid, $userId]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function decryptBrief(string $cipher): array
    {
        $plain = Crypto::decrypt($cipher);
        if (!is_string($plain)) throw new DomainException('No se pudo descifrar el encargo. Comprueba la clave de cifrado de esta instalación.');
        $brief = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($brief)) throw new DomainException('El encargo guardado no cumple el contrato.');
        return GuidedSiteContract::brief($brief);
    }

    private function markRetryable(string $uuid, int $userId, \Throwable $error): void
    {
        try {
            $state = $this->row($uuid, $userId);
            if (!$state || !in_array($state['state'], ['plan_ready', 'brief_saved'], true)) return;
            $code = $error instanceof DomainException ? 'validation_blocked' : 'apply_failed';
            $this->run('UPDATE editorial_guided_site_batches SET error_code=? WHERE batch_uuid=? AND user_id=? AND state IN (\'plan_ready\',\'brief_saved\')', [$code, $uuid, $userId]);
        } catch (\Throwable) {
            // Preserve the original exception and retry path.
        }
    }

    private function hasTable(string $table): bool
    {
        if (!preg_match('/\A[a-z_]+\z/D', $table)) return false;
        return (bool) $this->run('SHOW TABLES LIKE ?', [$table])->fetchColumn();
    }

    private function hasColumn(string $table, string $column): bool
    {
        if (!preg_match('/\A[a-z_]+\z/D', $table) || !preg_match('/\A[a-z_]+\z/D', $column)) return false;
        return (bool) $this->run("SHOW COLUMNS FROM `{$table}` LIKE ?", [$column])->fetch(PDO::FETCH_ASSOC);
    }

    private function assertUuid(string $uuid): void
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/iD', $uuid)) throw new DomainException('El identificador del lote no es válido.');
    }

    private function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $this->serviceStatements++;
        return $statement;
    }
}
