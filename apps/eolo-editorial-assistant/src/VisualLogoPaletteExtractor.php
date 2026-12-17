<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Models\MediaModel;
use DomainException;

final class VisualLogoPaletteExtractor
{
    public function __construct(private readonly ?MediaModel $media = null) {}

    /** Read a selected library image by database ID; never accepts a client path or URL. */
    public function extract(int $mediaId): array
    {
        if ($mediaId < 1 || !extension_loaded('gd') || !function_exists('imagecreatefromstring')) {
            throw new DomainException('La extracción local de paleta no está disponible.');
        }
        $item = ($this->media ?? new MediaModel())->findById($mediaId);
        if (!$item || !empty($item->deleted_at) || ($item->kind ?? '') !== 'image') {
            throw new DomainException('El recurso seleccionado no es una imagen activa de la biblioteca.');
        }
        $path = realpath((string) ($item->file_path ?? ''));
        $roots = [];
        foreach ([APPROOT . '/uploads', APPROOT . '/public/uploads'] as $candidate) {
            $root = realpath($candidate);
            if ($root !== false) $roots[] = $root . DIRECTORY_SEPARATOR;
        }
        if ($path === false || !array_filter($roots, static fn (string $root): bool => str_starts_with($path, $root))
            || !is_file($path) || filesize($path) > 10 * 1024 * 1024) {
            throw new DomainException('El archivo elegido no está dentro de la biblioteca local permitida.');
        }
        $info = @getimagesize($path);
        if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] > 2500 || $info[1] > 2500 || $info[0] * $info[1] > 5000000
            || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new DomainException('El logo debe ser una imagen JPEG, PNG o WebP de hasta cinco megapíxeles.');
        }
        $bytes = file_get_contents($path);
        $image = is_string($bytes) ? @imagecreatefromstring($bytes) : false;
        if (!$image) throw new DomainException('No se pudo leer el logo con el procesador local.');
        try {
            $width = imagesx($image);
            $height = imagesy($image);
            $counts = [];
            for ($y = 0; $y < 10; $y++) {
                for ($x = 0; $x < 10; $x++) {
                    $px = min($width - 1, (int) round(($x + 0.5) * $width / 10));
                    $py = min($height - 1, (int) round(($y + 0.5) * $height / 10));
                    $rgb = imagecolorat($image, $px, $py);
                    $rgba = imagecolorsforindex($image, $rgb);
                    if (($rgba['alpha'] ?? 0) > 100) continue;
                    $r = (int) (round($rgba['red'] / 16) * 16);
                    $g = (int) (round($rgba['green'] / 16) * 16);
                    $b = (int) (round($rgba['blue'] / 16) * 16);
                    $hex = sprintf('#%02X%02X%02X', min(255, $r), min(255, $g), min(255, $b));
                    $counts[$hex] = ($counts[$hex] ?? 0) + 1;
                }
            }
            arsort($counts);
            $palette = [];
            foreach (array_keys($counts) as $color) {
                if (!$palette || $this->distance($palette[0], $color) >= 35) $palette[] = $color;
                if (count($palette) === 3) break;
            }
            if (!$palette) throw new DomainException('No se encontraron colores opacos en el logo seleccionado.');
            return $palette;
        } finally {
            imagedestroy($image);
        }
    }

    private function distance(string $a, string $b): float
    {
        $rgbA = array_map('hexdec', str_split(substr($a, 1), 2));
        $rgbB = array_map('hexdec', str_split(substr($b, 1), 2));
        return sqrt(($rgbA[0] - $rgbB[0]) ** 2 + ($rgbA[1] - $rgbB[1]) ** 2 + ($rgbA[2] - $rgbB[2]) ** 2);
    }
}
