<?php

declare (strict_types=1);
namespace App\Apps\EoloCatalog;

use App\Models\MediaModel;
final class ProductInput
{
    public const AVAILABILITY = ['available' => 'Disponible', 'sold_out' => 'Agotado', 'inquiry' => 'Bajo consulta'];
    public const CURRENCIES = [
        'PEN',
        'USD',
        'EUR',
        'MXN',
        'COP',
        'CLP',
        'ARS',
        'BRL',
        'GBP',
        'CAD',
    ];
    public static function money(mixed $value): ?string
    {
        if ($value === '' || $value === null) {
            return null;
        }
        if (!is_scalar($value) || !preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/D', (string) $value)) {
            throw new \DomainException('Escribe un importe positivo o cero con hasta dos decimales.');
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $value), 2, '');
        return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 2, '0');
    }
    public static function url(mixed $value): string
    {
        if (!is_string($value) && $value !== null) {
            throw new \DomainException('Revisa el destino del botón.');
        }
        $url = is_string($value) ? trim($value) : '';
        if ($url === '') {
            return '';
        }
        if (preg_match('~^/(?!/)[^\s\\\\]*$~D', $url)) {
            return $url;
        }
        if (preg_match('~^(https?://|mailto:|tel:)~i', $url) && !preg_match('/[\x00-\x20<>"]/', $url)) {
            if (str_starts_with($url, 'http') && !filter_var($url, FILTER_VALIDATE_URL)) {
                throw new \DomainException('Revisa el destino del botón.');
            }
            return $url;
        }
        throw new \DomainException('Usa una URL https, una ruta del sitio, mailto o tel.');
    }
    public static function validate(array $input, int $limit, array $categories): array
    {
        foreach ([
            'title',
            'summary',
            'description',
            'features',
            'contact_label',
            'category_uuid',
            'availability',
            'price_mode',
            'currency',
            'amount',
            'contact_url',
            'has_variants',
            'featured',
        ] as $field) {
            if (isset($input[$field]) && !is_scalar($input[$field])) {
                return [[], [$field => 'Revisa el valor de este campo.']];
            }
        }
        $errors = [];
        $text = static fn($v, $length) => mb_substr(trim(strip_tags(is_string($v) ? $v : '')), 0, $length);
        $data = [];
        foreach ([
            'title' => 200,
            'summary' => 500,
            'description' => 20000,
            'features' => 4000,
            'contact_label' => 80,
        ] as $key => $length) {
            $data[$key] = $text($input[$key] ?? '', $length);
        }
        if ($data['title'] === '') {
            $errors['title'] = 'Escribe el título del producto.';
        }
        $data['category_uuid'] = $text($input['category_uuid'] ?? '', 32);
        if ($data['category_uuid'] !== '' && !isset($categories[$data['category_uuid']])) {
            $errors['category_uuid'] = 'Selecciona una categoría disponible.';
        }
        $data['availability'] = $input['availability'] ?? 'available';
        if (!isset(self::AVAILABILITY[$data['availability']])) {
            $errors['availability'] = 'Selecciona la disponibilidad.';
        }
        $data['price_mode'] = $input['price_mode'] ?? 'inquiry';
        if (!in_array($data['price_mode'], ['show', 'inquiry', 'hide'], true)) {
            $errors['price_mode'] = 'Selecciona cómo mostrar el precio.';
        }
        $data['currency'] = $input['currency'] ?? 'PEN';
        if (!in_array($data['currency'], self::CURRENCIES, true)) {
            $errors['currency'] = 'Selecciona una moneda admitida.';
        }
        try {
            $data['amount'] = self::money($input['amount'] ?? '');
        } catch (\DomainException $e) {
            $data['amount'] = (string) ($input['amount'] ?? '');
            $errors['amount'] = $e->getMessage();
        }
        if ($data['price_mode'] === 'show' && ($data['amount'] ?? null) === null) {
            $errors['amount'] ??= 'Introduce el precio que se mostrará.';
        }
        try {
            $data['contact_url'] = self::url($input['contact_url'] ?? '');
        } catch (\DomainException $e) {
            $errors['contact_url'] = $e->getMessage();
        }
        $data['featured'] = !empty($input['featured']);
        $images = is_array($input['images'] ?? null) ? array_values($input['images']) : [];
        if (count($images) > $limit) {
            $errors['images'] = "El máximo es {$limit} imágenes por producto.";
        }
        $data['images'] = [];
        foreach (array_slice($images, 0, $limit) as $image) {
            if (!is_array($image) || !is_int($image['media_id'] ?? null) && !is_string($image['media_id'] ?? null) || !ctype_digit((string) ($image['media_id'] ?? ''))) {
                $errors['images'] = 'Selecciona imágenes de la biblioteca.';
                continue;
            }
            $data['images'][] = ['media_id' => (int) $image['media_id'], 'alt' => $text($image['alt'] ?? '', 255)];
        }
        $ids = array_column($data['images'], 'media_id');
        if (count($ids) !== count(array_unique($ids))) {
            $errors['images'] = 'Cada imagen debe aparecer una sola vez.';
        }
        $media = (new MediaModel())->findByIds($ids);
        foreach ($ids as $id) {
            $row = $media[$id] ?? null;
            if (!$row || $row->deleted_at !== null || $row->kind !== 'image' || !str_starts_with($row->mime, 'image/')) {
                $errors['images'] = 'Una imagen ya no está disponible en la biblioteca.';
            }
        }
        $data['has_variants'] = !empty($input['has_variants']);
        $data['variants'] = [];
        $seen = [];
        $variants = is_array($input['variants'] ?? null) ? $input['variants'] : [];
        if (count($variants) > 100) {
            $errors['variants'] = 'El máximo es 100 combinaciones.';
        }
        foreach (array_slice($variants, 0, 100) as $index => $row) {
            if (!is_array($row)) {
                $errors['variants'] = 'Revisa las combinaciones.';
                continue;
            }
            foreach ([
                'size',
                'color',
                'swatch',
                'sku',
                'availability',
                'amount',
                'media_id',
            ] as $field) {
                if (isset($row[$field]) && !is_scalar($row[$field])) {
                    return [$data, ['variants' => 'Revisa los campos de cada combinación.']];
                }
            }
            $v = [];
            foreach ([
                'size' => 80,
                'color' => 80,
                'swatch' => 7,
                'sku' => 80,
            ] as $key => $length) {
                $v[$key] = $text($row[$key] ?? '', $length);
            }
            if ($v['size'] === '' && $v['color'] === '') {
                $errors['variants'] = 'Cada combinación necesita un tamaño o color.';
            }
            if ($v['swatch'] !== '' && !preg_match('/^#[a-f0-9]{6}$/iD', $v['swatch'])) {
                $errors['variants'] = 'Usa una muestra hexadecimal como #135DA8.';
            }
            $combination = mb_strtolower($v['size'] . '|' . $v['color']);
            if (isset($seen[$combination])) {
                $errors['variants'] = 'Hay una combinación repetida.';
            }
            $seen[$combination] = true;
            $v['availability'] = $row['availability'] ?? '';
            if ($v['availability'] !== '' && !isset(self::AVAILABILITY[$v['availability']])) {
                $errors['variants'] = 'Revisa la disponibilidad de cada combinación.';
            }
            try {
                $v['amount'] = self::money($row['amount'] ?? '');
            } catch (\DomainException $e) {
                $errors['variants'] = $e->getMessage();
            }
            $v['media_id'] = (int) ($row['media_id'] ?? 0);
            if ($v['media_id'] && !in_array($v['media_id'], $ids, true)) {
                $errors['variants'] = 'La imagen de la variante debe estar en la galería del producto.';
            }
            $data['variants'][] = $v;
        }
        if ($data['has_variants'] && !$data['variants']) {
            $errors['variants'] = 'Añade al menos una combinación.';
        }
        return [$data, $errors];
    }
}
