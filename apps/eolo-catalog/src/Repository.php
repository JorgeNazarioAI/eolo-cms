<?php

declare (strict_types=1);
namespace App\Apps\EoloCatalog;

use App\Core\Database;
use App\Core\CacheService;
use App\Models\AppModel;
final class Repository
{
    private \PDO $pdo;
    public function __construct()
    {
        $this->pdo = Database::getInstance()->getPdo();
    }

    public function config(): array
    {
        $raw = (array) (new AppModel())->getSettings('eolo-catalog');
        $base = $raw['route_base'] ?? 'catalogo';
        return [
            'route_base' => is_string($base) && preg_match('/^[a-z0-9-]{1,80}$/D', $base) ? $base : 'catalogo',
            'image_limit' => max(1, min(30, (int) ($raw['image_limit'] ?? 8))),
            'contact_label' => mb_substr(strip_tags((string) ($raw['contact_label'] ?? 'Consultar por este producto')), 0, 80),
            'contact_url' => $this->safeContact($raw['contact_url'] ?? ''),
        ];
    }

    private function safeContact($value): string
    {
        try {
            return ProductInput::url($value);
        } catch (\DomainException) {
            return '';
        }
    }

    public function categories(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT * FROM app_catalog_categories ORDER BY name')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $out[$row['uuid']] = $row;
        }
        return $out;
    }

    public function category(string $name, string $uuid = ''): array
    {
        $name = trim(strip_tags($name));
        if ($name === '' || mb_strlen($name) > 120) throw new \DomainException('Escribe un nombre de entre 1 y 120 caracteres.');
        if ($uuid !== '') {
            $query = $this->pdo->prepare('SELECT uuid FROM app_catalog_categories WHERE uuid=?');
            $query->execute([$uuid]);
            if (!$query->fetchColumn()) throw new \DomainException('La categoría ya no está disponible.');
            try {
                $this->pdo->prepare('UPDATE app_catalog_categories SET name=? WHERE uuid=?')->execute([$name,$uuid]);
            } catch (\PDOException $error) {
                if ($error->getCode() === '23000') throw new \DomainException('Ya existe otra categoría con ese nombre.');
                throw $error;
            }
        } else {
            $this->pdo->prepare('INSERT INTO app_catalog_categories(uuid,name) VALUES(?,?) ON DUPLICATE KEY UPDATE uuid=uuid')
                ->execute([bin2hex(random_bytes(16)),$name]);
        }
        $query = $this->pdo->prepare('SELECT * FROM app_catalog_categories WHERE name=?');
        $query->execute([$name]);
        (new CacheService())->clearAll();
        return $query->fetch(\PDO::FETCH_ASSOC);
    }

    public function categoryCounts(): array
    {
        $query = $this->pdo->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(draft_json,'$.category_uuid')) AS category_uuid, COUNT(*) AS total
            FROM app_catalog_products WHERE state<>'archived' GROUP BY JSON_UNQUOTE(JSON_EXTRACT(draft_json,'$.category_uuid'))");
        return array_column($query->fetchAll(\PDO::FETCH_ASSOC),'total','category_uuid');
    }

    public function find(string $uuid): ?array
    {
        $q = $this->pdo->prepare('SELECT * FROM app_catalog_products WHERE uuid=?');
        $q->execute([$uuid]);
        return $q->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    public function listing(array $filters, bool $admin = false, int $page = 1, int $limit = 24): array
    {
        $where = $admin ? ['1=1'] : ["state='published'", "public_json IS NOT NULL"];
        $params = [];
        if (($filters['q'] ?? '') !== '') {
            $where[] = $admin ? 'title LIKE ?' : "JSON_UNQUOTE(JSON_EXTRACT(public_json,'\$.title')) LIKE ?";
            $params[] = '%' . mb_substr((string) $filters['q'], 0, 200) . '%';
        }
        if (($filters['category'] ?? '') !== '') {
            $where[] = 'category_uuid=?';
            $params[] = (string) $filters['category'];
        }
        if ($admin && in_array($filters['state'] ?? '', ['draft', 'published', 'archived'], true)) {
            $where[] = 'state=?';
            $params[] = $filters['state'];
        }
        if (!empty($filters['featured'])) {
            $where[] = 'featured=1';
        }
        if (!$admin && (($filters['size'] ?? '') !== '' || ($filters['color'] ?? '') !== '')) {
            $variant = [];
            foreach (['size', 'color'] as $key) {
                if (($filters[$key] ?? '') !== '') {
                    $variant[$key] = (string) $filters[$key];
                }
            }
            $where[] = "JSON_EXTRACT(public_json,'\$.has_variants') = true AND JSON_CONTAINS(JSON_EXTRACT(public_json,'\$.variants'), ?)";
            $params[] = json_encode($variant, JSON_THROW_ON_ERROR);
        }
        $sql = implode(' AND ', $where);
        $q = $this->pdo->prepare("SELECT COUNT(*) FROM app_catalog_products WHERE {$sql}");
        $q->execute($params);
        $count = (int) $q->fetchColumn();
        $limit = max(1, min(100, $limit));
        $page = max(1, min($page, max(1, (int) ceil($count / $limit))));
        $offset = ($page - 1) * $limit;
        $order = match ($filters['order'] ?? 'newest') {
            'title' => "JSON_UNQUOTE(JSON_EXTRACT(" . ($admin ? 'draft_json' : 'public_json') . ",'\$.title')) ASC",
            'oldest' => 'published_at ASC, uuid ASC',
            default => 'published_at DESC, uuid ASC',
        };
        $q = $this->pdo->prepare("SELECT * FROM app_catalog_products WHERE {$sql} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}");
        $q->execute($params);
        return [
            'rows' => $q->fetchAll(\PDO::FETCH_ASSOC),
            'total' => $count,
            'page' => $page,
            'pages' => (int) ceil($count / $limit),
        ];
    }

    public function save(string $uuid, array $data, int $version): string
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if ($uuid === 'new') {
            $uuid = bin2hex(random_bytes(16));
            $this->pdo->prepare('INSERT INTO app_catalog_products(uuid,title,draft_json) VALUES(?,?,?)')->execute([$uuid, $data['title'], $json]);
        } else {
            $q = $this->pdo->prepare('UPDATE app_catalog_products SET title=?,draft_json=?,version=version+1 WHERE uuid=? AND version=?');
            $q->execute([
                $data['title'],
                $json,
                $uuid,
                $version,
            ]);
            if (!$q->rowCount()) {
                throw new \DomainException('La ficha cambió en otra sesión. Recarga antes de volver a guardar.');
            }
        }
        return $uuid;
    }

    /** Remove only a still-unpublished draft at the exact version created by an assistant proposal. */
    public function discardDraft(string $uuid, int $version): bool
    {
        $statement = $this->pdo->prepare("DELETE FROM app_catalog_products WHERE uuid=? AND state='draft' AND public_json IS NULL AND version=?");
        $statement->execute([$uuid, $version]);
        return $statement->rowCount() === 1;
    }

    public function publish(string $uuid, int $version): void
    {
        $row = $this->find($uuid);
        if (!$row) {
            throw new \DomainException('Producto no encontrado.');
        }
        [$data, $errors] = ProductInput::validate(json_decode($row['draft_json'], true), $this->config()['image_limit'], $this->categories());
        if (!$data['images']) {
            $errors['images'] = 'Añade una portada antes de publicar.';
        }
        if ($errors) {
            throw new \DomainException(implode(' ', $errors));
        }
        $q = $this->pdo->prepare("UPDATE app_catalog_products SET public_json=?,category_uuid=?,featured=?,state='published',published_at=NOW(),version=version+1 WHERE uuid=? AND version=?");
        $q->execute([
            json_encode($data, JSON_THROW_ON_ERROR),
            $data['category_uuid'] ?: null,
            (int) $data['featured'],
            $uuid,
            $version,
        ]);
        if (!$q->rowCount()) {
            throw new \DomainException('La ficha cambió. Recarga antes de publicar.');
        }
        (new CacheService())->clearAll();
    }

    public function archive(string $uuid, int $version): void
    {
        $q = $this->pdo->prepare("UPDATE app_catalog_products SET state='archived',public_json=NULL,version=version+1 WHERE uuid=? AND version=?");
        $q->execute([$uuid, $version]);
        if (!$q->rowCount()) {
            throw new \DomainException('La ficha cambió. Recarga antes de archivar.');
        }
        (new CacheService())->clearAll();
    }

    public function duplicate(string $uuid): string
    {
        $row = $this->find($uuid);
        if (!$row) {
            throw new \DomainException('Producto no encontrado.');
        }
        $data = json_decode($row['draft_json'], true);
        $data['title'] = mb_substr($data['title'] . ' (copia)', 0, 200);
        return $this->save('new', $data, 0);
    }

    public function manual(array $refs): array
    {
        $refs = array_values(array_filter($refs, static fn($id) => is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id)));
        if (!$refs) {
            return [];
        }
        $q = $this->pdo->prepare("SELECT * FROM app_catalog_products WHERE state='published' AND public_json IS NOT NULL AND uuid IN (" . implode(',', array_fill(0, count($refs), '?')) . ')');
        $q->execute($refs);
        $map = array_column($q->fetchAll(\PDO::FETCH_ASSOC), null, 'uuid');
        return array_values(array_intersect_key(array_replace(array_fill_keys($refs, null), $map), $map));
    }

    /** Load only explicitly referenced unpublished products for editor previews. */
    public function manualDrafts(array $refs): array
    {
        $refs = array_values(array_filter($refs, static fn($id) => is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id)));
        if (!$refs) {
            return [];
        }
        $q = $this->pdo->prepare("SELECT * FROM app_catalog_products WHERE state='draft' AND uuid IN (" . implode(',', array_fill(0, count($refs), '?')) . ')');
        $q->execute($refs);
        $map = array_column($q->fetchAll(\PDO::FETCH_ASSOC), null, 'uuid');
        return array_values(array_intersect_key(array_replace(array_fill_keys($refs, null), $map), $map));
    }

    /** Include published pages, working versions and reusable blocks that match either version. */
    public function usages(string $uuid): array
    {
        $product = $this->find($uuid);
        if (!$product) {
            return [];
        }
        $draft = json_decode($product['draft_json'], true);
        $published = json_decode($product['public_json'] ?? '{}', true);
        $categories = array_filter([$draft['category_uuid'] ?? '', $published['category_uuid'] ?? '']);
        $featured = !empty($draft['featured']) || !empty($published['featured']);
        $result = [];
        $sources = ["SELECT CONCAT(p.title,' · /',p.slug) AS name,s.content_json AS payload FROM sections s JOIN pages p ON p.id=s.page_id WHERE s.type='product_catalog'", "SELECT CONCAT(p.title,' · /',p.slug) AS name,w.payload_json AS payload FROM page_working_versions w JOIN pages p ON p.id=w.page_id", "SELECT name,content_json AS payload FROM reusable_sections WHERE type='product_catalog'"];
        foreach ($sources as $sql) {
            foreach ($this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                if ($this->referencesProduct(json_decode($row['payload'], true), $uuid, $categories, $featured)) {
                    $result[$row['name']] = true;
                }
            }
        }
        return array_keys($result);
    }

    private function referencesProduct(mixed $node, string $uuid, array $categories, bool $featured): bool
    {
        if (!is_array($node)) {
            return false;
        }
        $source = $node['source'] ?? 'manual';
        if (in_array($uuid, (array) ($node['product_refs'] ?? []), true) || $source === 'category' && in_array($node['category_ref'] ?? '', $categories, true) || $source === 'featured' && $featured) {
            return true;
        }
        foreach ($node as $key => $child) {
            if ($key === 'content_json' && is_string($child)) {
                $child = json_decode($child, true);
            }
            if (is_array($child) && $this->referencesProduct($child, $uuid, $categories, $featured)) {
                return true;
            }
        }
        return false;
    }

    public function facets(): array
    {
        $out = ['size' => [], 'color' => []];
        foreach ($this->pdo->query("SELECT public_json FROM app_catalog_products WHERE state='published' AND public_json IS NOT NULL")->fetchAll(\PDO::FETCH_COLUMN) as $json) {
            $data = json_decode($json, true);
            if (empty($data['has_variants'])) {
                continue;
            }
            foreach ($data['variants'] as $variant) {
                foreach (array_keys($out) as $key) {
                    if ($variant[$key] !== '') {
                        $out[$key][$variant[$key]] = true;
                    }
                }
            }
        }
        foreach ($out as &$values) {
            $values = array_keys($values);
            sort($values);
        }
        return $out;
    }
}
