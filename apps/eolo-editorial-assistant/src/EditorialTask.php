<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use DomainException;

final readonly class EditorialTask
{
    private const TASKS = ['proofread', 'summarize', 'article', 'product', 'seo', 'translate', 'alt'];
    private const LANGUAGES = ['es', 'en', 'pt'];
    private const TONES = ['neutral', 'formal', 'warm', 'direct'];
    private const LENGTHS = ['short', 'medium', 'long'];

    private function __construct(
        public string $task,
        public string $target,
        public string $field,
        public string $source,
        public string $language,
        public string $tone,
        public string $length,
        public string $goal,
        public string $sectionType = '',
        public int $targetId = 0,
        public string $productId = '',
        public int $sectionId = 0,
        public int $imageIndex = 0,
        public int $version = 0,
        public int $draftVersion = 0,
    ) {}

    public static function fromArray(array $input): self
    {
        $task = self::scalar($input, 'task', 24);
        $target = self::scalar($input, 'target', 32);
        $field = self::scalar($input, 'field', 64);
        $source = self::scalar($input, 'source', 20000);
        $language = self::scalar($input, 'language', 2, 'es');
        $tone = self::scalar($input, 'tone', 16, 'neutral');
        $length = self::scalar($input, 'length', 16, 'medium');
        $goal = self::scalar($input, 'goal', 500);
        $sectionType = self::scalar($input, 'section_type', 64);
        $targetId = filter_var($input['target_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX]]);
        $productId = self::scalar($input, 'product_id', 32);
        $sectionId = filter_var($input['section_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX]]);
        $imageIndex = filter_var($input['image_index'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 99]]);
        $version = filter_var($input['version'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX]]);
        $draftVersion = filter_var($input['draft_version'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX]]);

        if (!in_array($task, self::TASKS, true) || !in_array($language, self::LANGUAGES, true)
            || !in_array($tone, self::TONES, true) || !in_array($length, self::LENGTHS, true)
            || !in_array($target, ['page', 'page_seo', 'blog', 'blog_new', 'product', 'product_new', 'product_alt'], true)
            || $targetId === false || $sectionId === false || $imageIndex === false || $version === false || $draftVersion === false || mb_strlen($source) > 20000 || mb_strlen($goal) > 500) {
            throw new DomainException('Revisa la acción y los datos del encargo.');
        }
        if ($task === 'article' && $target !== 'blog_new') throw new DomainException('El artículo debe partir de un borrador nuevo.');
        if ($task === 'product' && $target !== 'product_new') throw new DomainException('La ficha debe partir de un borrador nuevo.');
        if ($task === 'alt' && $target !== 'product_alt') throw new DomainException('El texto alternativo requiere una imagen seleccionada en una ficha.');
        if (!in_array($task, ['article', 'product'], true) && trim($source) === '') throw new DomainException('Selecciona o escribe el texto de origen.');
        if (in_array($task, ['article', 'product'], true) && trim($source) === '') throw new DomainException('Describe los hechos que la propuesta puede utilizar.');

        if ($productId !== '' && !preg_match('/\A[a-f0-9]{32}\z/D', $productId)) throw new DomainException('La ficha seleccionada no es válida.');
        return new self($task, $target, $field, $source, $language, $tone, $length, $goal, $sectionType, $targetId, $productId, $sectionId, $imageIndex, $version, $draftVersion);
    }

    /** @return list<string> */
    public function allowedFields(): array
    {
        if ($this->task === 'article') return ['title', 'excerpt', 'content', 'seo_meta_title', 'seo_meta_description'];
        if ($this->task === 'product') return ['title', 'summary', 'description', 'features'];
        if ($this->task === 'seo') return ['seo_meta_title', 'seo_meta_description'];
        if ($this->task === 'alt') return ['alt'];
        if ($this->target === 'page') {
            $definition = \App\Core\SectionSchema::definition($this->sectionType);
            $fields = $definition['contract']['proposal_text_fields'] ?? [];
            return in_array($this->field, $fields, true) ? [$this->field] : [];
        }
        $map = [
            'blog' => ['title', 'content', 'excerpt', 'seo_meta_title', 'seo_meta_description'],
            'blog_new' => ['title', 'content', 'excerpt', 'seo_meta_title', 'seo_meta_description'],
            'product' => ['title', 'summary', 'description', 'features'],
            'product_new' => ['title', 'summary', 'description', 'features'],
            'product_alt' => ['alt'],
        ];
        return in_array($this->field, $map[$this->target] ?? [], true) ? [$this->field] : [];
    }

    private static function scalar(array $input, string $key, int $limit, string $default = ''): string
    {
        $value = $input[$key] ?? $default;
        if (!is_string($value) || mb_strlen($value) > $limit) throw new DomainException('El campo ' . $key . ' supera el límite permitido.');
        return $value;
    }
}
