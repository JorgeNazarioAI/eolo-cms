<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

/** Deterministic local provider. This class never performs network requests. */
final class MockEditorialProvider implements EditorialProviderInterface
{
    public function propose(EditorialTask $task): array
    {
        $source = trim(strip_tags($task->source));
        $fields = [];
        $notes = [];
        $value = match ($task->task) {
            'proofread' => $this->proofread($source),
            'summarize' => $this->summarize($source),
            'translate' => $this->translate($source, $task->language, $notes),
            'seo' => null,
            'article' => null,
            'product' => null,
            'alt' => $this->alt($source, $notes),
            default => '',
        };

        if ($task->task === 'seo') {
            $fields['seo_meta_title'] = mb_substr($source, 0, 60);
            $fields['seo_meta_description'] = mb_substr($this->summarize($source), 0, 160);
            if (mb_strlen($source) < 120) $notes[] = 'El texto es demasiado breve para resumirlo en una descripción SEO distinta. Añade contenido del artículo y vuelve a probar.';
        } elseif ($task->task === 'article') {
            $sentences = $this->sentences($source);
            if (count($sentences) < 2) $notes[] = 'Añade hechos y contexto antes de redactar un artículo.';
            $fields = [
                'title' => mb_substr($sentences[0] ?? $source, 0, 100),
                'excerpt' => mb_substr($this->summarize($source), 0, 1000),
                'content' => implode("\n\n", $sentences),
                'seo_meta_title' => mb_substr($sentences[0] ?? $source, 0, 60),
                'seo_meta_description' => mb_substr($this->summarize($source), 0, 160),
            ];
        } elseif ($task->task === 'product') {
            $sentences = $this->sentences($source);
            if (count($sentences) < 2) $notes[] = 'Verifica materiales, medidas y características antes de usar la ficha.';
            $fields = [
                'title' => mb_substr($sentences[0] ?? $source, 0, 200),
                'summary' => mb_substr($this->summarize($source), 0, 500),
                'description' => mb_substr(implode("\n\n", $sentences), 0, 20000),
                'features' => '',
            ];
        } else {
            $fields[$task->field] = $value;
        }

        if ($task->task === 'summarize' && $value === $source) {
            $notes[] = 'El texto es demasiado breve para crear un resumen más corto. Añade más contenido o selecciona un fragmento mayor.';
        }

        if (trim($source) === '') $notes[] = 'Falta información suficiente para proponer contenido.';
        return ['schema' => 1, 'fields' => $fields, 'needs_verification' => array_values(array_unique($notes))];
    }

    public function name(): string { return 'mock'; }
    public function model(): string { return 'mock-editorial-v1'; }
    public function estimateCost(EditorialTask $task): float { return 0.0; }
    public function timeoutSeconds(): int { return 1; }

    private function proofread(string $text): string
    {
        $text = preg_replace('/\bqeu\b/ui', 'que', $text) ?? $text;
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    private function summarize(string $text): string
    {
        $sentences = $this->sentences($text);
        if (count($sentences) <= 1) {
            if (mb_strlen($text) <= 180) return mb_substr($text, 0, 500);
            return mb_substr($text, 0, 157) . '…';
        }
        $summary = count($sentences) === 2 && mb_strlen($text) > 180 ? $sentences[0] : implode(' ', array_slice($sentences, 0, 2));
        return mb_substr($summary, 0, 500);
    }

    private function translate(string $text, string $language, array &$notes): string
    {
        $dictionaries = [
            'en' => ['hola' => 'hello', 'servicios' => 'services', 'empresa' => 'company', 'calidad' => 'quality', 'gracias' => 'thank you'],
            'pt' => ['hola' => 'olá', 'servicios' => 'serviços', 'empresa' => 'empresa', 'calidad' => 'qualidade', 'gracias' => 'obrigado'],
            'es' => ['hello' => 'hola', 'services' => 'servicios', 'company' => 'empresa', 'quality' => 'calidad', 'thank you' => 'gracias'],
        ];
        $translated = str_ireplace(array_keys($dictionaries[$language]), array_values($dictionaries[$language]), $text);
        $notes[] = 'Traducción de muestra del simulador. Revisa gramática, nombres y expresiones antes de usarla.';
        return $translated;
    }

    private function alt(string $description, array &$notes): string
    {
        if (mb_strlen($description) < 12) {
            $notes[] = 'Describe los elementos visibles de la imagen. El simulador no analiza archivos de imagen.';
            return '';
        }
        return mb_substr($description, 0, 255);
    }

    /** @return list<string> */
    private function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn(string $part): bool => $part !== ''));
    }
}
