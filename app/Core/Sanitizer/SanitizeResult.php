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

namespace App\Core\Sanitizer;

/**
 * Immutable result of SvgSanitizer::sanitize().
 *
 * Two terminal states: ok() with the sanitized markup, or reject() with a
 * machine-readable code (`too_large`, `xml_parse_failed`, `hostile_content`,
 * etc.) that the caller can route to a 4xx response and a log line.
 */
final class SanitizeResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $markup = '',
        public readonly int $removedCount = 0,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly string $rejectReason = '',
        public readonly array $context = [],
    ) {}

    public static function ok(string $markup, int $removed, ?int $w, ?int $h): self
    {
        return new self(
            ok: true,
            markup: $markup,
            removedCount: $removed,
            width: $w,
            height: $h,
        );
    }

    public static function reject(string $reason, array $context = []): self
    {
        return new self(ok: false, rejectReason: $reason, context: $context);
    }
}
