<?php

declare (strict_types=1);
namespace App\Apps\EoloCatalog;

use App\Models\MediaModel;
final class CatalogView
{
    /** All media in a listing/section batch are loaded in one query. */
    public static function products(array $rows, bool $showPrices = true, bool $detail = false, bool $draft = false): array
    {
        $data = [];
        $ids = [];
        foreach ($rows as $row) {
            $product = json_decode($row[$draft ? 'draft_json' : 'public_json'] ?? '{}', true);
            if (!$product) {
                continue;
            }
            $product['uuid'] = $row['uuid'];
            $data[] = $product;
            $images = $detail ? $product['images'] : array_slice($product['images'], 0, 1);
            $ids = array_merge($ids, array_column($images, 'media_id'));
        }
        $media = (new MediaModel())->findByIds($ids);
        $config = (new Repository())->config();
        foreach ($data as &$product) {
            $product['url'] = URLROOT . '/' . $config['route_base'] . '/' . $product['uuid'];
            $product['contact_label'] = $product['contact_label'] ?: $config['contact_label'];
            $product['contact_url'] = $product['contact_url'] ?: $config['contact_url'];
            if ($product['contact_url'] && !str_starts_with($product['contact_url'], 'tel:')) {
                $key = str_starts_with($product['contact_url'], 'mailto:') ? 'body' : (preg_match('~^https?://(?:wa\.me|(?:api|web)\.whatsapp\.com)/~i', $product['contact_url']) ? 'text' : 'producto');
                $product['contact_url'] .= (str_contains($product['contact_url'], '?') ? '&' : '?') . http_build_query([$key => $product['title']]);
            }
            $images = $detail ? $product['images'] : array_slice($product['images'], 0, 1);
            $product['images'] = [];
            foreach ($images as $image) {
                $file = $media[$image['media_id']] ?? null;
                if (!$file || $file->deleted_at !== null) {
                    continue;
                }
                $url = self::imageUrl($file->url);
                $thumb = self::imageUrl($file->thumb_url ?: $file->url);
                $root = defined('PUBLICROOT') ? PUBLICROOT : APPROOT;
                $size = is_file($root . $file->url) ? @getimagesize($root . $file->url) : false;
                $thumbPath = $root . ($file->thumb_url ?: $file->url);
                $thumbSize = is_file($thumbPath) ? @getimagesize($thumbPath) : false;
                $product['images'][] = $image + [
                    'url' => $url,
                    'thumb' => $thumb,
                    'thumb_width' => $thumbSize[0] ?? $size[0] ?? 800,
                    'width' => $size[0] ?? 800,
                    'height' => $size[1] ?? 800,
                ];
            }
            $product['price_text'] = self::price($product, $showPrices);
            if (!$showPrices || $product['price_mode'] !== 'show') {
                unset($product['amount'], $product['currency']);
            }
            if (!$product['has_variants']) {
                $product['variants'] = [];
            }
            foreach ($product['variants'] as &$variant) {
                $variant['availability'] = $variant['availability'] ?: $product['availability'];
                if ($showPrices && $product['price_mode'] === 'show') {
                    $variant['price_text'] = $product['currency'] . ' ' . ($variant['amount'] ?? $product['amount']);
                } else {
                    unset($variant['amount']);
                    $variant['price_text'] = $product['price_text'];
                }
            }
            unset($variant);
            // Cards contain no variant prices or gallery payload.
            if (!$detail) {
                unset($product['variants']);
            }
        }
        return $data;
    }
    private static function imageUrl(string $url): string
    {
        return str_starts_with($url, '/') ? URLROOT . $url : '';
    }
    private static function price(array $product, bool $show): string
    {
        if (!$show || $product['price_mode'] === 'hide') {
            return '';
        }
        return $product['price_mode'] === 'inquiry' ? 'Consultar precio' : $product['currency'] . ' ' . $product['amount'];
    }
}
