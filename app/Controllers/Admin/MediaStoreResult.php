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

/**
 * Immutable result of MediaController::storeFile().
 *
 * Callers from the icon upload flow consume `sanitizedMarkup`, `widthPx`,
 * `heightPx` to populate `custom_icons`. Regular media uploads ignore them.
 */
final class MediaStoreResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly int $mediaId = 0,
        public readonly string $relativeUrl = '',
        public readonly string $mime = '',
        public readonly int $sizeBytes = 0,
        public readonly ?string $sanitizedMarkup = null,
        public readonly ?int $widthPx = null,
        public readonly ?int $heightPx = null,
        public readonly string $errorCode = '',
        public readonly string $errorMessage = '',
        public readonly array $errorContext = [],
    ) {}

    public static function ok(array $data): self
    {
        return new self(
            ok: true,
            mediaId: (int) ($data['media_id'] ?? 0),
            relativeUrl: (string) ($data['relative_url'] ?? ''),
            mime: (string) ($data['mime'] ?? ''),
            sizeBytes: (int) ($data['size'] ?? 0),
            sanitizedMarkup: $data['sanitized_markup'] ?? null,
            widthPx: $data['width_px'] ?? null,
            heightPx: $data['height_px'] ?? null,
        );
    }

    public static function fail(string $code, string $message, array $context = []): self
    {
        return new self(
            ok: false,
            errorCode: $code,
            errorMessage: $message,
            errorContext: $context,
        );
    }
}
