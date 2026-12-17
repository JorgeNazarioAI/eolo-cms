<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\CacheService;
use App\Core\Database;
use App\Core\BrandingPresenter;
use App\Models\SettingsModel;
use PDO;
use RuntimeException;

/** Draft, compare, publish and restore workflow for global visual settings. */
final class DesignSystemWorkflow
{
    public const STATE_KEY = 'brand_design_workflow';
    public const HEADER_SETTINGS_KEYS = [
        'bg_opacity', 'bg_style', 'bg_opacity_bottom', 'transition_speed', 'header_layout',
        'top_bar_enabled', 'top_bar_schedule_text', 'top_bar_schedule_icon', 'top_bar_link_text',
        'top_bar_link_url', 'top_bar_link_icon', 'top_bar_social',
        'contact_card1_enabled', 'contact_card1_title', 'contact_card1_text', 'contact_card1_icon',
        'contact_card2_enabled', 'contact_card2_title', 'contact_card2_text', 'contact_card2_icon',
        'extended_logo_size', 'extended_logo_alignment', 'extended_transparent_hero',
        'bottom_bar_extra_text', 'bottom_bar_extra_icon', 'bottom_bar_search_enabled',
        'extended_scroll_behavior',
    ];
    private const HISTORY_LIMIT = 20;
    private const LIVE_KEYS = [
        'brand_colors',
        BrandColorLibrary::KEY,
        'brand_distribution',
        'brand_menu_styles',
        'brand_public_theme',
        'brand_typography',
        'menu_style',
        DesignSystem::KEY,
    ];

    private SettingsModel $settings;

    public function __construct(?SettingsModel $settings = null)
    {
        $this->settings = $settings ?? new SettingsModel();
    }

    public function currentSnapshot(bool $lock = false): array
    {
        $read = fn (string $key) => $lock
            ? $this->settings->getForUpdate($key)
            : $this->settings->get($key);
        $theme = self::asArray($read('brand_public_theme'));
        $menu = self::asArray($read('menu_style'));
        $headerSettings = array_intersect_key($menu, array_flip(self::headerSettingsKeys()));
        return self::sanitizeSnapshot([
            'brand_colors' => $read('brand_colors'),
            BrandColorLibrary::KEY => $read(BrandColorLibrary::KEY),
            'brand_distribution' => $read('brand_distribution'),
            'brand_menu_styles' => $read('brand_menu_styles'),
            'brand_public_theme' => ['mode' => $theme['mode'] ?? 'light'],
            'brand_typography' => $read('brand_typography'),
            'brand_header_button' => $menu,
            'brand_header_settings' => $headerSettings,
            DesignSystem::KEY => $read(DesignSystem::KEY),
        ]);
    }

    public static function sanitizeSnapshot(array $snapshot): array
    {
        $theme = self::asArray($snapshot['brand_public_theme'] ?? null);
        return [
            'brand_colors' => BrandingPresenter::sanitize($snapshot['brand_colors'] ?? []),
            BrandColorLibrary::KEY => BrandColorLibrary::fromStorage($snapshot[BrandColorLibrary::KEY] ?? []),
            'brand_distribution' => BrandingPresenter::sanitizeDistribution($snapshot['brand_distribution'] ?? []),
            'brand_menu_styles' => BrandingPresenter::sanitizeMenuStyles($snapshot['brand_menu_styles'] ?? []),
            'brand_public_theme' => ['mode' => BrandingPresenter::publicTheme($theme['mode'] ?? null)],
            'brand_typography' => BrandingPresenter::sanitizeTypography($snapshot['brand_typography'] ?? []),
            'brand_header_button' => self::sanitizeHeaderButton(self::asArray($snapshot['brand_header_button'] ?? null)),
            'brand_header_settings' => array_intersect_key(
                self::asArray($snapshot['brand_header_settings'] ?? null),
                array_flip(self::headerSettingsKeys())
            ),
            DesignSystem::KEY => DesignSystem::sanitize($snapshot[DesignSystem::KEY] ?? []),
        ];
    }

    public function liveVersion(): string
    {
        return self::version($this->currentSnapshot());
    }

    public static function version(array $snapshot): string
    {
        return hash('sha256', json_encode(self::sanitizeSnapshot($snapshot), JSON_THROW_ON_ERROR));
    }

    public function state(): array
    {
        $raw = $this->settings->get(self::STATE_KEY);
        return self::normalizeState(self::asArray($raw));
    }

    /**
     * Stage a proposal. Stale live snapshots or stale draft editors are rejected.
     * @return array{ok:bool,conflict?:string,draft?:array}
     */
    public function saveDraft(array $proposal, string $expectedLiveVersion, string $expectedDraftVersion, int $userId, ?callable $beforeCommit = null): array
    {
        $pdo = Database::getInstance()->getPdo();
        $pdo->beginTransaction();
        try {
            $result = $this->saveDraftInCurrentTransaction($proposal, $expectedLiveVersion, $expectedDraftVersion, $userId, $beforeCommit);
            if (empty($result['ok'])) {
                $pdo->rollBack();
                return $result;
            }
            $pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** Stage a draft as part of a larger transaction that coordinates pages or menus. */
    public function saveDraftInCurrentTransaction(array $proposal, string $expectedLiveVersion, string $expectedDraftVersion, int $userId, ?callable $beforeCommit = null): array
    {
        $pdo = Database::getInstance()->getPdo();
        if (!$pdo->inTransaction()) throw new RuntimeException('Se requiere una transacción activa para coordinar el borrador de identidad.');
        $proposal = self::sanitizeSnapshot($proposal);
        $this->ensureStateRow($pdo);
        $state = $this->lockedState($pdo);
        $current = $this->currentSnapshot(true);
        if (!hash_equals(self::version($current), $expectedLiveVersion)) return ['ok' => false, 'conflict' => 'live'];
        $existingVersion = (string) ($state['draft']['version'] ?? '');
        if (!hash_equals($existingVersion, $expectedDraftVersion)) return ['ok' => false, 'conflict' => 'draft'];

        $state['sequence']++;
        $now = gmdate('c');
        $draft = [
            'id' => $state['sequence'],
            'version' => bin2hex(random_bytes(16)),
            'base_version' => self::version($current),
            'base_snapshot' => $current,
            'proposal' => $proposal,
            'created_by' => $userId,
            'created_at' => $state['draft']['created_at'] ?? $now,
            'updated_at' => $now,
        ];
        $state['draft'] = $draft;
        $this->writeState($state);
        if ($beforeCommit !== null) $beforeCommit($draft);
        return ['ok' => true, 'draft' => $draft];
    }

    /** Publish the reviewed draft and invalidate public HTML only after commit. */
    public function publish(string $expectedDraftVersion, int $userId): array
    {
        $pdo = Database::getInstance()->getPdo();
        $this->ensureStateRow($pdo);
        $pdo->beginTransaction();
        try {
            $state = $this->lockedState($pdo);
            $draft = $state['draft'] ?? null;
            if (!is_array($draft) || !hash_equals((string) ($draft['version'] ?? ''), $expectedDraftVersion)) {
                $pdo->rollBack();
                return ['ok' => false, 'conflict' => 'draft'];
            }
            $before = $this->currentSnapshot(true);
            if (!hash_equals(self::version($before), (string) ($draft['base_version'] ?? ''))) {
                $pdo->rollBack();
                return ['ok' => false, 'conflict' => 'live'];
            }
            $proposal = self::sanitizeSnapshot($draft['proposal'] ?? []);
            $headerChanges = [];
            foreach ($proposal['brand_header_button'] as $key => $value) {
                if (($before['brand_header_button'][$key] ?? null) !== $value) $headerChanges[$key] = $value;
            }
            foreach ($proposal['brand_header_settings'] as $key => $value) {
                if (($before['brand_header_settings'][$key] ?? null) !== $value) $headerChanges[$key] = $value;
            }
            foreach ($proposal as $key => $value) {
                if (in_array($key, ['brand_header_button', 'brand_header_settings'], true)) continue;
                if (!$this->settings->set($key, $value)) {
                    throw new RuntimeException('No se pudo publicar el ajuste global: ' . $key);
                }
            }
            if ($headerChanges) {
                $menuStyle = self::asArray($this->settings->getForUpdate('menu_style'));
                if (!$this->settings->set('menu_style', array_replace($menuStyle, $headerChanges))) {
                    throw new RuntimeException('No se pudo publicar la configuración del botón de cabecera.');
                }
            }
            $state['sequence']++;
            $revision = [
                'id' => $state['sequence'],
                'version' => self::version($proposal),
                'snapshot' => $proposal,
                'published_by' => $userId,
                'published_at' => gmdate('c'),
            ];
            array_unshift($state['history'], $revision);
            $state['history'] = array_slice($state['history'], 0, self::HISTORY_LIMIT);
            $state['draft'] = null;
            $this->writeState($state);
            $pdo->commit();
            (new CacheService())->clearAll();
            return ['ok' => true, 'revision' => $revision, 'before' => $before, 'after' => $proposal];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public function discardDraft(string $expectedDraftVersion): bool
    {
        $pdo = Database::getInstance()->getPdo();
        $pdo->beginTransaction();
        try {
            if (!$this->discardDraftInCurrentTransaction($expectedDraftVersion)) {
                $pdo->rollBack();
                return false;
            }
            return $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    /** Discard a staged draft inside the caller's atomic batch transaction. */
    public function discardDraftInCurrentTransaction(string $expectedDraftVersion): bool
    {
        $pdo = Database::getInstance()->getPdo();
        if (!$pdo->inTransaction()) throw new RuntimeException('Se requiere una transacción activa para coordinar el borrador de identidad.');
        $this->ensureStateRow($pdo);
        $state = $this->lockedState($pdo);
        if (!is_array($state['draft'])
            || !hash_equals((string) ($state['draft']['version'] ?? ''), $expectedDraftVersion)) return false;
        $state['draft'] = null;
        $this->writeState($state);
        return true;
    }

    /** Restore a published revision by staging it as a new, reviewable draft. */
    public function restoreRevision(int $revisionId, string $expectedLiveVersion, string $expectedDraftVersion, int $userId): array
    {
        $state = $this->state();
        foreach ($state['history'] as $revision) {
            if ((int) ($revision['id'] ?? 0) === $revisionId && is_array($revision['snapshot'] ?? null)) {
                return $this->saveDraft($revision['snapshot'], $expectedLiveVersion, $expectedDraftVersion, $userId);
            }
        }
        return ['ok' => false, 'conflict' => 'revision'];
    }

    /** Human-readable paths used by the compare table. */
    public static function compare(array $before, array $after): array
    {
        $left = self::flatten(self::sanitizeSnapshot($before));
        $right = self::flatten(self::sanitizeSnapshot($after));
        $paths = array_unique(array_merge(array_keys($left), array_keys($right)));
        $changes = [];
        foreach ($paths as $path) {
            $from = $left[$path] ?? null;
            $to = $right[$path] ?? null;
            if ($from === $to) continue;
            $changes[] = ['path' => $path, 'from' => $from, 'to' => $to];
        }
        return $changes;
    }

    private function ensureStateRow(PDO $pdo): void
    {
        $statement = $pdo->prepare('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)');
        $statement->execute([self::STATE_KEY, json_encode(['draft' => null, 'history' => [], 'sequence' => 0], JSON_THROW_ON_ERROR)]);
    }

    private function lockedState(PDO $pdo): array
    {
        $statement = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = ? FOR UPDATE');
        $statement->execute([self::STATE_KEY]);
        return self::normalizeState(json_decode((string) $statement->fetchColumn(), true) ?: []);
    }

    private function writeState(array $state): void
    {
        if (!$this->settings->set(self::STATE_KEY, self::normalizeState($state))) {
            throw new RuntimeException('No se pudo guardar el estado del sistema de diseño.');
        }
    }

    private static function normalizeState(array $state): array
    {
        $state += ['draft' => null, 'history' => [], 'sequence' => 0];
        if (isset($state['draft']) && is_array($state['draft'])) {
            if (isset($state['draft']['base_snapshot']) && is_array($state['draft']['base_snapshot'])) {
                $state['draft']['base_snapshot'] = self::sanitizeSnapshot($state['draft']['base_snapshot']);
            }
            if (isset($state['draft']['proposal']) && is_array($state['draft']['proposal'])) {
                $state['draft']['proposal'] = self::sanitizeSnapshot($state['draft']['proposal']);
            }
        }
        $history = is_array($state['history']) ? $state['history'] : [];
        $state['history'] = array_values(array_filter($history, static function ($entry): bool {
            return is_array($entry) && is_array($entry['snapshot'] ?? null);
        }));
        foreach ($state['history'] as &$entry) {
            $entry['snapshot'] = self::sanitizeSnapshot($entry['snapshot']);
        }
        unset($entry);
        $state['sequence'] = max(0, (int) $state['sequence']);
        return $state;
    }

    private static function flatten(array $value, string $prefix = ''): array
    {
        $flat = [];
        foreach ($value as $key => $child) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($child)) $flat += self::flatten($child, $path);
            else $flat[$path] = $child;
        }
        return $flat;
    }

    private static function asArray(mixed $value): array
    {
        if (is_array($value)) return $value;
        if (is_object($value)) return json_decode(json_encode($value, JSON_THROW_ON_ERROR), true) ?: [];
        return [];
    }

    private static function sanitizeHeaderButton(array $input): array
    {
        $clean = BrandingPresenter::sanitizeHeaderButton($input);
        $enabled = $input['cta_enabled'] ?? null;
        $clean['cta_enabled'] = in_array($enabled, [1, '1', true], true) ? 1 : 0;
        return $clean;
    }

    public static function headerSettingsKeys(): array
    {
        return array_merge(self::HEADER_SETTINGS_KEYS, array_keys(\App\Services\MobileLogo::DEFAULTS), array_keys(HeaderLogoSize::LIMITS));
    }
}
