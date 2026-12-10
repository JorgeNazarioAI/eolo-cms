<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Sanitizer\SvgSanitizer;
use DomainException;

final class BrandImageUpload
{
    public const FIELDS = ['site_logo_dark', 'site_logo_light', 'favicon'];

    public static function rules(string $field): array
    {
        $icon = $field === 'favicon';
        return [
            'extensions' => $icon ? ['png', 'ico', 'svg', 'webp'] : ['png', 'webp', 'svg', 'jpg', 'jpeg'],
            'maxMB' => $icon ? 1 : 2,
            'targetKB' => $icon ? 50 : 200,
        ];
    }

    /** Return verified bytes. SVGs are saved only after sanitization. */
    public static function read(string $field, array $upload): string
    {
        $rule = self::rules($field);
        $limit = $rule['maxMB'] * 1048576;
        $sizeError = 'Reduce el archivo a un máximo de ' . $rule['maxMB'] . ' MB y vuelve a seleccionarlo.';
        $error = $upload['error'] ?? UPLOAD_ERR_PARTIAL;
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new DomainException($sizeError);
        }
        if ($error !== UPLOAD_ERR_OK || !is_string($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
            throw new DomainException('La carga quedó incompleta. Vuelve a seleccionar el archivo.');
        }
        $ext = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $rule['extensions'], true)) {
            throw new DomainException('Exporta la imagen como ' . implode(', ', $rule['extensions']) . '.');
        }
        $bytes = file_get_contents($upload['tmp_name'], false, null, 0, $limit + 1);
        if ($bytes === false || strlen($bytes) > $limit) {
            throw new DomainException($sizeError);
        }
        return self::verify($field, $ext, $bytes);
    }

    public static function verify(string $field, string $ext, string $bytes): string
    {
        $icon = $field === 'favicon';
        if ($ext === 'svg') {
            $result = (new SvgSanitizer())->sanitize($bytes, false, self::rules($field)['maxMB'] * 1048576);
            if (!$result->ok) {
                throw new DomainException('Exporta un SVG válido con trazados simples o usa PNG.');
            }
            if ($icon) {
                $root = simplexml_load_string($result->markup);
                $box = preg_split('/[\s,]+/', trim((string) $root['viewBox']));
                $w = $result->width;
                $h = $result->height;
                if (count($box) === 4) {
                    [$w, $h] = [(float) $box[2], (float) $box[3]];
                }
                if (!$w || $w <= 0 || $w != $h) {
                    throw new DomainException('Exporta el favicon con un área de dibujo cuadrada.');
                }
            }
            return $result->markup;
        }
        if ($icon && $ext === 'ico' && self::validIcon($bytes)) {
            return $bytes;
        }
        $info = @getimagesizefromstring($bytes);
        $type = ['jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP][$ext] ?? null;
        if (!$info || $info[2] !== $type) {
            throw new DomainException('El contenido no coincide con el formato. Exporta de nuevo la imagen.');
        }
        if ($icon && $info[0] !== $info[1]) {
            throw new DomainException('Exporta el favicon en un lienzo cuadrado.');
        }
        if ($info[0] * $info[1] > 16000000) {
            throw new DomainException('Reduce la resolución a 16 megapíxeles o menos.');
        }
        if (!function_exists('imagecreatefromstring') || !@imagecreatefromstring($bytes)) {
            throw new DomainException('No se pudo leer la imagen. Vuelve a exportarla o prueba un SVG.');
        }
        return $bytes;
    }

    /** ICO directories can contain several PNG or Windows bitmap frames. */
    private static function validIcon(string $bytes): bool
    {
        if (strlen($bytes) < 22 || substr($bytes, 0, 4) !== "\x00\x00\x01\x00") {
            return false;
        }
        $count = unpack('v', substr($bytes, 4, 2))[1];
        $directoryEnd = 6 + 16 * $count;
        if (!$count || $directoryEnd > strlen($bytes)) {
            return false;
        }
        for ($i = 0; $i < $count; ++$i) {
            $entry = unpack('Cw/Ch/x6/Vsize/Voffset', substr($bytes, 6 + 16 * $i, 16));
            $side = $entry['w'] ?: 256;
            if ($entry['w'] !== $entry['h'] || $entry['offset'] < $directoryEnd || $entry['offset'] + $entry['size'] > strlen($bytes)) {
                return false;
            }
            $frame = substr($bytes, $entry['offset'], $entry['size']);
            $png = @getimagesizefromstring($frame);
            if ($png && $png[2] === IMAGETYPE_PNG && $png[0] === $side && $png[1] === $side && function_exists('imagecreatefromstring') && @imagecreatefromstring($frame)) {
                continue;
            }
            if (strlen($frame) < 40) {
                return false;
            }
            $dib = unpack('Vheader/Vw/Vh/vplanes/vbits/Vcompression/x12/Vcolors', $frame);
            if ($dib['header'] !== 40 || $dib['w'] !== $side || $dib['h'] !== 2 * $side || $dib['planes'] !== 1 || $dib['compression'] !== 0 || !in_array($dib['bits'], [1, 4, 8, 16, 24, 32], true)) {
                return false;
            }
            $colors = $dib['colors'] ?: ($dib['bits'] <= 8 ? 1 << $dib['bits'] : 0);
            $required = 40 + 4 * $colors + 4 * (int) ceil($side * $dib['bits'] / 32) * $side;
            if (strlen($frame) < $required) {
                return false;
            }
        }
        return true;
    }
}
