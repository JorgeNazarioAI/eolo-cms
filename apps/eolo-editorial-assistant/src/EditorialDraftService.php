<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Database;
use App\Core\SectionSchema;
use App\Models\BlogModel;
use App\Services\BlogAutosaveService;
use App\Services\PageRevisionService;
use App\Services\SectionEditInput;
use App\Services\SectionEditService;
use App\Models\PageModel;
use App\Apps\EoloCatalog\ProductInput;
use App\Apps\EoloCatalog\Repository;
use DomainException;

final class EditorialDraftService
{
    public function __construct(private readonly ?EditorialHistoryStore $history = null) {}

    public function apply(EditorialTask $task, array $fields, int $userId): array
    {
        if (array_diff(array_keys($fields), $task->allowedFields()) || !$fields) throw new DomainException('La propuesta no coincide con los campos elegidos.');
        return match ($task->target) {
            'page' => $this->applyPage($task, $fields, $userId),
            'page_seo' => $this->applyPageSeo($task, $fields, $userId),
            'blog', 'blog_new' => $this->applyBlog($task, $fields, $userId),
            'product', 'product_new', 'product_alt' => $this->applyProduct($task, $fields, $userId),
            default => throw new DomainException('Este destino no se puede guardar como borrador.'),
        };
    }

    public function restore(int $historyId, int $userId, int $expectedVersion, int $draftVersion = 0): array
    {
        $history = ($this->history ?? new EditorialHistoryStore())->find($historyId, $userId);
        if (!$history) throw new DomainException('No se encontró una propuesta recuperable.');
        $recordedVersion = (int) ($history['applied_version'] ?? -1);
        $versionToCheck = in_array($history['target_type'], ['blog', 'blog_new'], true) ? $draftVersion : $expectedVersion;
        if ($recordedVersion !== $versionToCheck) throw new DomainException('El borrador cambió desde la propuesta. Se conserva para evitar sobrescribir tus ediciones.');
        if (!empty($history['before']['__created_product'])) {
            $repository = new Repository();
            if (!$repository->discardDraft((string) $history['target_id'], $expectedVersion)) throw new DomainException('La ficha cambió después de crearla. Se conserva como borrador.');
            return ['target_id' => (string) $history['target_id'], 'restored' => true, 'deleted_draft' => true];
        }
        $restoreTask = $history['target_type'] === 'page_seo' ? 'seo' : ($history['target_type'] === 'product_alt' ? 'alt' : 'proofread');
        $task = EditorialTask::fromArray([
            'task' => $restoreTask, 'target' => $history['target_type'], 'field' => explode(',', (string) $history['field_name'])[0],
            'source' => 'restauración del borrador', 'target_id' => (int) $history['target_id'],
            'product_id' => preg_match('/\A[a-f0-9]{32}\z/D', (string) $history['target_id']) ? (string) $history['target_id'] : '',
            'section_id' => (int) ($history['target_sub_id'] ?? 0), 'image_index' => (int) ($history['target_sub_id'] ?? 0),
            'version' => $expectedVersion, 'draft_version' => $draftVersion, 'section_type' => (string) ($history['section_type'] ?? ''),
        ]);
        $result = $this->apply($task, (array) $history['before'], $userId);
        return $result + ['restored' => true];
    }

    private function applyPage(EditorialTask $task, array $fields, int $userId): array
    {
        $pageId = $task->targetId;
        $revisions = new PageRevisionService();
        if (!$pageId || !$task->sectionId || $revisions->version($pageId) !== $task->version) throw new DomainException('La página cambió. La propuesta se conserva para que puedas copiarla o descartarla.');
        $draft = $revisions->working($pageId);
        $section = null;
        foreach ($draft['sections'] ?? [] as $row) if ((int) $row['id'] === $task->sectionId) { $section = $row; break; }
        if (!$section || (string) $section['type'] !== $task->sectionType) throw new DomainException('La sección cambió o ya no está disponible.');
        $field = array_key_first($fields);
        $proposal = ['type' => $task->sectionType, 'schema_version' => (int) (SectionSchema::definition($task->sectionType)['contract']['schema_version'] ?? 1), 'content' => [$field => $fields[$field]], 'settings' => []];
        [$content, $settings, $errors] = SectionSchema::validateProposal($proposal);
        if ($errors) throw new DomainException(reset($errors));
        $currentContent = (array) json_decode((string) ($section['content_json'] ?? '{}'), true);
        $before = [$field => (string) ($currentContent[$field] ?? '')];
        $merged = $currentContent;
        $merged[$field] = $content[$field];
        $edit = new SectionEditInput($pageId, $task->sectionId, $userId, $task->version, $merged, (array) json_decode((string) ($section['settings_json'] ?? '{}'), true), 'page', 'manual');
        $saved = (new SectionEditService($revisions, new PageModel()))->save($edit);
        if (!$saved->ok) throw new DomainException($saved->message ?? 'No se pudo guardar el borrador de la página.');
        $id = ($this->history ?? new EditorialHistoryStore())->record($userId, 'page', (string) $pageId, (string) $field, $before, [$field => $content[$field]], $task->version + 1, $task->sectionId, $task->sectionType);
        return ['target_id' => (string) $pageId, 'version' => $task->version + 1, 'history_id' => $id];
    }

    private function applyPageSeo(EditorialTask $task, array $fields, int $userId): array
    {
        $pageId = $task->targetId;
        $revisions = new PageRevisionService();
        if (!$pageId || $revisions->version($pageId) !== $task->version) throw new DomainException('La página cambió. La propuesta se conserva para que puedas revisarla.');
        $draft = $revisions->working($pageId);
        $before = [];
        foreach ($fields as $field => $_) $before[$field] = (string) ($draft['seo'][$this->seoStorageField($field)] ?? '');
        $result = $revisions->mutateWorking($pageId, $userId, $task->version, function (array &$working) use ($fields): void {
            foreach ($fields as $field => $value) $working['seo'][$this->seoStorageField($field)] = mb_substr($value, 0, $field === 'seo_meta_title' ? 255 : 320);
        }, 'manual');
        if (empty($result['ok'])) throw new DomainException('La página cambió en otra sesión. La propuesta se conserva.');
        $id = ($this->history ?? new EditorialHistoryStore())->record($userId, 'page_seo', (string) $pageId, (string) array_key_first($fields), $before, $fields, (int) $result['version']);
        return ['target_id' => (string) $pageId, 'version' => (int) $result['version'], 'history_id' => $id];
    }

    private function applyBlog(EditorialTask $task, array $fields, int $userId): array
    {
        $postId = $task->target === 'blog_new' ? 0 : $task->targetId;
        $model = new BlogModel();
        $post = $postId ? $model->getById($postId) : null;
        if ($postId && (!$post || (int) ($post->edit_version ?? 0) !== $task->version)) throw new DomainException('El artículo cambió. La propuesta se conserva en el editor.');
        $service = new BlogAutosaveService(Database::getInstance()->getPdo());
        $current = $service->read($postId, $userId);
        if ($current['save_version'] !== $task->draftVersion) throw new DomainException('El borrador del artículo cambió. La propuesta se conserva en el editor.');
        $payload = $current['payload'];
        if (!$payload && $post) {
            $pdo = Database::getInstance()->getPdo();
            $categories = $pdo->prepare('SELECT category_id FROM blog_post_categories WHERE post_id=? ORDER BY category_id');
            $categories->execute([$postId]);
            $tags = $pdo->prepare('SELECT t.name FROM blog_post_tags pt JOIN blog_tags t ON t.id=pt.tag_id WHERE pt.post_id=? ORDER BY t.name');
            $tags->execute([$postId]);
            $seo = (new \App\Models\SeoMetaModel())->get('post', $postId);
            $payload = BlogAutosaveService::payload([
                'title' => $post->title ?? '', 'slug' => $post->slug ?? '', 'content' => $post->content ?? '',
                'excerpt' => $post->excerpt ?? '', 'status' => $post->status ?? 'draft', 'published_at' => $post->published_at ?? '',
                'featured_image_id' => (string) ($post->featured_image_id ?? ''), 'show_author' => (string) ($post->show_author ?? '0'),
                'allow_comments' => (string) ($post->allow_comments ?? '0'), 'categories' => $categories->fetchAll(\PDO::FETCH_COLUMN),
                'tags' => implode(', ', $tags->fetchAll(\PDO::FETCH_COLUMN)), 'seo_meta_title' => $seo->meta_title ?? '',
                'seo_meta_description' => $seo->meta_description ?? '',
            ]);
        }
        foreach ($fields as $field => $value) $payload[$field] = $field === 'content' ? $this->plainTextAsHtml($value) : $value;
        $saved = $service->save($postId, $userId, $post ? (int) $post->edit_version : 0, $task->draftVersion, $payload);
        if (empty($saved['ok'])) throw new DomainException('El artículo cambió en otra sesión. La propuesta sigue disponible.');
        $old = [];
        foreach ($fields as $field => $_) $old[$field] = (string) ($current['payload'][$field] ?? ($post->{$field} ?? ''));
        $id = ($this->history ?? new EditorialHistoryStore())->record($userId, $task->target, (string) $postId, (string) array_key_first($fields), $old, $fields, (int) ($saved['save_version'] ?? 0));
        return ['target_id' => (string) $postId, 'version' => (int) ($post->edit_version ?? 0), 'draft_version' => $saved['save_version'], 'history_id' => $id];
    }

    private function applyProduct(EditorialTask $task, array $fields, int $userId): array
    {
        $repository = new Repository();
        $isNew = $task->target === 'product_new';
        $uuid = $isNew ? 'new' : $task->productId;
        if (!$isNew && $uuid === '') throw new DomainException('Selecciona una ficha válida.');
        $row = $isNew ? null : $repository->find($uuid);
        if (!$isNew && (!$row || (int) $row['version'] !== $task->version || $row['state'] === 'archived')) throw new DomainException('La ficha cambió o ya no está disponible.');
        $data = $isNew ? [
            'title' => '', 'summary' => '', 'description' => '', 'category_uuid' => '', 'images' => [], 'variants' => [],
            'price_mode' => 'inquiry', 'amount' => null, 'currency' => 'PEN', 'availability' => 'available',
            'has_variants' => false, 'featured' => false, 'features' => '', 'contact_label' => '', 'contact_url' => '',
        ] : (json_decode((string) $row['draft_json'], true) ?: []);
        $old = [];
        foreach ($fields as $field => $value) {
            $old[$field] = $field === 'alt' ? (string) ($data['images'][$task->imageIndex]['alt'] ?? '') : (string) ($data[$field] ?? '');
            if ($field === 'alt') {
                $index = $task->imageIndex;
                if (!isset($data['images'][$index])) throw new DomainException('La imagen seleccionada ya no pertenece a esta ficha.');
                $data['images'][$index]['alt'] = $value;
            } else $data[$field] = $value;
        }
        [$normalized, $errors] = ProductInput::validate($data, $repository->config()['image_limit'], $repository->categories());
        if ($errors) throw new DomainException(reset($errors));
        $uuid = $repository->save($uuid, $normalized, $isNew ? 0 : $task->version);
        $stored = $repository->find($uuid);
        $newVersion = (int) ($stored['version'] ?? 1);
        $before = $isNew ? ['__created_product' => true] : $old;
        $id = ($this->history ?? new EditorialHistoryStore())->record($userId, $isNew ? 'product_new' : $task->target, $uuid, (string) array_key_first($fields), $before, $fields, $newVersion, $task->imageIndex);
        return ['target_id' => $uuid, 'version' => $newVersion, 'history_id' => $id, 'draft_url' => URLROOT . '/admin/apps/eolo-catalog/edit/' . $uuid];
    }

    private function plainTextAsHtml(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode('', array_map(static fn(string $paragraph): string => '<p>' . htmlspecialchars($paragraph, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>', $paragraphs));
    }

    private function seoStorageField(string $field): string
    {
        return $field === 'seo_meta_title' ? 'meta_title' : 'meta_description';
    }
}
