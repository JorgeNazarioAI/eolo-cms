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
namespace App\Core;

/**
 * Schema.org JSON-LD builder.
 *
 * Produces clean, valid structured-data graphs from already-sanitized input.
 * Pure data assembly — no DB, no request state. The frontend layout combines
 * the global graphs (Organization + WebSite, plus LocalBusiness when the admin
 * enabled the local SEO block) into a single <script type="application/ld+json">
 * with @graph; per-entity graphs (Article, FAQ, custom) are emitted alongside.
 *
 * Empty fields are dropped so the output never carries blank properties.
 */
class SchemaBuilder
{
    /** @param array{name:string,url:string,logo?:string,sameAs?:array<int,string>} $d */
    public static function organization(array $d): array
    {
        $node = [
            '@type' => 'Organization',
            '@id'   => rtrim($d['url'], '/') . '/#organization',
            'name'  => $d['name'],
            'url'   => $d['url'],
        ];
        if (!empty($d['logo']))   $node['logo'] = $d['logo'];
        $same = array_values(array_filter($d['sameAs'] ?? []));
        if ($same) $node['sameAs'] = $same;
        return $node;
    }

    /** @param array{name:string,url:string} $d */
    public static function website(array $d): array
    {
        $base = rtrim($d['url'], '/');
        return [
            '@type'     => 'WebSite',
            '@id'       => $base . '/#website',
            'name'      => $d['name'],
            'url'       => $d['url'],
            'publisher' => ['@id' => $base . '/#organization'],
        ];
    }

    /**
     * @param array<string,mixed> $d name,url,phone,email,street,city,region,
     *        postal_code,country,lat,lng,price_range,image,opening_hours,
     *        maps_url,business_type
     */
    public static function localBusiness(array $d): ?array
    {
        if (empty($d['name'])) return null;
        $base = rtrim((string) ($d['url'] ?? ''), '/');

        $type = (string) ($d['business_type'] ?? '');
        $node = [
            '@type' => $type !== '' ? $type : 'LocalBusiness',
            '@id'   => $base . '/#localbusiness',
            'name'  => $d['name'],
        ];
        if ($base !== '')               $node['url']         = $base;
        if (!empty($d['phone']))        $node['telephone']   = $d['phone'];
        if (!empty($d['email']))        $node['email']       = $d['email'];
        if (!empty($d['image']))        $node['image']       = $d['image'];
        if (!empty($d['price_range']))  $node['priceRange']  = $d['price_range'];

        $address = array_filter([
            '@type'           => 'PostalAddress',
            'streetAddress'   => $d['street']      ?? '',
            'addressLocality' => $d['city']        ?? '',
            'addressRegion'   => $d['region']      ?? '',
            'postalCode'      => $d['postal_code'] ?? '',
            'addressCountry'  => $d['country']     ?? '',
        ]);
        if (count($address) > 1) $node['address'] = $address;

        if (!empty($d['lat']) && !empty($d['lng'])) {
            $node['geo'] = [
                '@type'     => 'GeoCoordinates',
                'latitude'  => (float) $d['lat'],
                'longitude' => (float) $d['lng'],
            ];
        }
        if (!empty($d['opening_hours'])) $node['openingHours'] = $d['opening_hours'];
        if (!empty($d['maps_url']))      $node['hasMap']       = $d['maps_url'];

        return $node;
    }

    /**
     * @param array<int,array{question:string,answer:string}> $qas
     */
    public static function faqPage(array $qas): ?array
    {
        $items = [];
        foreach ($qas as $qa) {
            $q = trim((string) ($qa['question'] ?? ''));
            $a = trim((string) ($qa['answer'] ?? ''));
            if ($q === '' || $a === '') continue;
            $items[] = [
                '@type'          => 'Question',
                'name'           => $q,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a],
            ];
        }
        if (!$items) return null;
        return ['@type' => 'FAQPage', 'mainEntity' => $items];
    }

    /**
     * Wrap one or more graph nodes into a single JSON-LD document string.
     * Slashes stay escaped (json_encode default) so a value can never close
     * the surrounding </script>. Returns '' when there's nothing to emit.
     *
     * @param array<int,array<string,mixed>> $nodes
     */
    public static function toJsonLd(array $nodes): string
    {
        $nodes = array_values(array_filter($nodes));
        if (!$nodes) return '';

        $doc = ['@context' => 'https://schema.org'];
        if (count($nodes) === 1) {
            $doc += $nodes[0];
        } else {
            $doc['@graph'] = $nodes;
        }
        return (string) json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
