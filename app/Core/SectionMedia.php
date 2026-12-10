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

namespace App\Core;

/** Shared media reference traversal for rendering, cleanup and template exchange. */
final class SectionMedia
{
    private const ID_KEYS = [
        'media_id', 'background_media_id', 'background_video_id', 'right_media_id',
        'left_media_id', 'logo_media_id', 'image_id', 'bg_image_id', 'background_image_id',
        'left_image_id', 'right_image_id', 'video_id', 'thumbnail_id', 'featured_image_id',
        'image_media_id', 'video_media_id', 'og_image_id',
    ];

    /** @return int[] Unique positive media IDs in a decoded section or JSON string. */
    public static function idsFrom(mixed $content): array
    {
        if (is_string($content)) $content = json_decode($content);
        $ids = [];
        // The visitor used here returns the original value and does not edit the input.
        self::walk($content, static function (int $id, mixed $value) use (&$ids) {
            $ids[$id] = true;
            return $value;
        });
        return array_keys($ids);
    }

    /**
     * Missing assets are cleared so a source ID never resolves to unrelated
     * media in the destination. Retains JSON objects and arrays as authored.
     */
    public static function remapJson(string $json, array $idMap): string
    {
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        self::walk($data, static fn (int $id) => $idMap[$id] ?? null);
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function walk(mixed &$node, callable $visit): void
    {
        if (!is_array($node) && !is_object($node)) return;
        foreach ($node as $key => &$value) {
            if ((is_int($value) || (is_string($value) && ctype_digit($value)))
                && (int) $value > 0 && in_array($key, self::ID_KEYS, true)) {
                $next = $visit((int) $value, $value);
                if ($next !== $value) $value = $next;
            } elseif (is_array($value) || is_object($value)) {
                self::walk($value, $visit);
            }
        }
        unset($value);
    }
}
