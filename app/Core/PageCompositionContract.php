<?php
declare(strict_types=1);

namespace App\Core;

/** Versioned, intentionally shallow page composition contract. */
final class PageCompositionContract
{
    public const VERSION = 2;
    public const ROW_TYPE = 'layout_row';
    public const MAX_NODES = 200;
    public const MAX_DEPTH = 2; // page -> row -> section
    public const MAX_COLUMNS = 2;
    public const MAX_GAP_PX = 128;
    public const SLOTS = ['column_1', 'column_2'];
    public const RATIOS = ['1:1', '1:2', '2:1'];

    public static function defaults(): array
    {
        return [
            'schema_version' => self::VERSION,
            'columns' => 2,
            'ratio' => '1:1',
            'gap_px' => 24,
            'align_items' => 'stretch',
            'stack_mobile' => true,
        ];
    }

    /** Normalize settings accepted only by structural row nodes. */
    public static function normalizeSettings(array $settings): array
    {
        $unknown = array_diff(array_keys($settings), array_keys(self::defaults()));
        if ($unknown) throw new \DomainException('La fila contiene ajustes fuera del contrato.');

        $defaults = self::defaults();
        $version = $settings['schema_version'] ?? $defaults['schema_version'];
        $columns = $settings['columns'] ?? $defaults['columns'];
        $ratio = $settings['ratio'] ?? $defaults['ratio'];
        $gap = $settings['gap_px'] ?? $defaults['gap_px'];
        $alignItems = $settings['align_items'] ?? $defaults['align_items'];
        $stack = $settings['stack_mobile'] ?? $defaults['stack_mobile'];

        if (!is_int($version) || $version !== self::VERSION) {
            throw new \DomainException('La versión de composición no es compatible para editar o publicar.');
        }
        if (!is_int($columns) || !in_array($columns, [1, 2], true)) {
            throw new \DomainException('Una fila admite una o dos columnas.');
        }
        if (!is_string($ratio) || !in_array($ratio, self::RATIOS, true)) {
            throw new \DomainException('La proporción de columnas no está permitida.');
        }
        if ($columns === 1) $ratio = '1:1';
        if (!is_int($gap) || $gap < 0 || $gap > self::MAX_GAP_PX) {
            throw new \DomainException('La separación debe estar entre 0 y ' . self::MAX_GAP_PX . ' px.');
        }
        if (!is_string($alignItems) || !in_array($alignItems, ['stretch', 'start', 'center', 'end'], true)) {
            throw new \DomainException('La alineación vertical no es válida.');
        }
        if (!is_bool($stack)) throw new \DomainException('El apilamiento móvil debe ser booleano.');

        return [
            'schema_version' => self::VERSION,
            'columns' => $columns,
            'ratio' => $ratio,
            'gap_px' => $gap,
            'align_items' => $alignItems,
            'stack_mobile' => $stack,
        ];
    }

    public static function isContainer(string $type): bool
    {
        return $type === self::ROW_TYPE;
    }

    /** Existing Apps are not assumed to support nesting unless they opt in. */
    public static function allowsChild(string $type): bool
    {
        if ($type === self::ROW_TYPE) return false;
        $definition = SectionSchema::definition($type);
        return $definition !== null && (bool) ($definition['container_compatible'] ?? false);
    }
}
