<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

/** Deterministic local visual provider. It never opens a network connection. */
final class MockVisualProposalProvider implements VisualProposalProviderInterface
{
    private const VARIANTS = [
        [
            'id' => 'ocean', 'label' => ['es' => 'Océano sereno', 'en' => 'Calm ocean', 'pt' => 'Oceano sereno'],
            'colors' => ['primary' => '#0B5C74', 'secondary' => '#15414E', 'accent' => '#E8A838', 'bg_body' => '#F4F9FB', 'bg_section' => '#FFFFFF', 'text_body' => '#18333B', 'text_heading' => '#15323B'],
            'font' => 'Lato', 'body_size' => '16px', 'heading_scale' => '1.15', 'gap' => '96px', 'mobile_gap' => '48px', 'padding' => '28px', 'radius' => '12px', 'shadow' => 'soft',
        ],
        [
            'id' => 'forest', 'label' => ['es' => 'Bosque cercano', 'en' => 'Welcoming forest', 'pt' => 'Floresta acolhedora'],
            'colors' => ['primary' => '#1F6B4F', 'secondary' => '#23443A', 'accent' => '#D29B2F', 'bg_body' => '#F5F8F4', 'bg_section' => '#FFFFFF', 'text_body' => '#1C3028', 'text_heading' => '#17382B'],
            'font' => 'Lato', 'body_size' => '16px', 'heading_scale' => '1.15', 'gap' => '80px', 'mobile_gap' => '40px', 'padding' => '28px', 'radius' => '12px', 'shadow' => 'soft',
        ],
        [
            'id' => 'terracotta', 'label' => ['es' => 'Terracota cálida', 'en' => 'Warm terracotta', 'pt' => 'Terracota acolhedora'],
            'colors' => ['primary' => '#93452F', 'secondary' => '#412C35', 'accent' => '#D5A044', 'bg_body' => '#FBF7F3', 'bg_section' => '#FFFFFF', 'text_body' => '#35251F', 'text_heading' => '#35251F'],
            'font' => 'Lato', 'body_size' => '16px', 'heading_scale' => '1.15', 'gap' => '96px', 'mobile_gap' => '48px', 'padding' => '32px', 'radius' => '12px', 'shadow' => 'raised',
        ],
    ];

    public function propose(array $context, array $targets, array $logoPalette = []): array
    {
        $language = in_array($context['language'] ?? 'es', ['es', 'en', 'pt'], true) ? $context['language'] : 'es';
        $variants = [];
        foreach (self::VARIANTS as $definition) {
            $colors = $definition['colors'];
            if ($logoPalette) {
                foreach (['primary', 'secondary', 'accent'] as $index => $token) {
                    if (isset($logoPalette[$index]) && preg_match('/\A#[0-9A-Fa-f]{6}\z/', $logoPalette[$index])) $colors[$token] = strtoupper($logoPalette[$index]);
                }
            }
            $buttonText = \App\Core\BrandingPresenter::contrast($colors['primary'], '#FFFFFF')
                >= \App\Core\BrandingPresenter::contrast($colors['primary'], '#111827') ? '#FFFFFF' : '#111827';
            $variants[] = [
                'id' => $definition['id'],
                'label' => $definition['label'][$language],
                'changes' => [
                    'brand_colors.primary' => $colors['primary'],
                    'brand_colors.secondary' => $colors['secondary'],
                    'brand_colors.accent' => $colors['accent'],
                    'brand_colors.bg_body' => $colors['bg_body'],
                    'brand_colors.bg_section' => $colors['bg_section'],
                    'brand_colors.text_body' => $colors['text_body'],
                    'brand_colors.text_heading' => $colors['text_heading'],
                    'brand_colors.link' => $colors['primary'],
                    'brand_colors.btn_primary_bg' => $colors['primary'],
                    'brand_colors.btn_primary_text' => $buttonText,
                    'brand_typography.font_heading' => $definition['font'],
                    'brand_typography.font_body' => $definition['font'],
                    'brand_typography.size_body' => $definition['body_size'],
                    'brand_typography.size_heading' => $definition['heading_scale'],
                    'brand_design_tokens.section_gap_desktop' => $definition['gap'],
                    'brand_design_tokens.section_gap_mobile' => $definition['mobile_gap'],
                    'brand_design_tokens.card_padding' => $definition['padding'],
                    'brand_design_tokens.radius_md' => $definition['radius'],
                    'brand_design_tokens.shadow_level' => $definition['shadow'],
                ],
                'warnings' => $logoPalette ? ['Los colores sugeridos se extrajeron localmente del logo seleccionado; revisa el contraste en los fondos reales.'] : [],
            ];
        }

        $sections = [];
        foreach ($targets as $target) {
            $candidate = !empty($target['existing']);
            $type = (string) $target['type'];
            $contentFields = (array) ($target['fields'] ?? []);
            $mediaReferences = [];
            foreach ((array) ($target['media_fields'] ?? []) as $field) {
                if (!in_array($field, ['background_media_id', 'right_media_id'], true)) continue;
                $available = $context['available_media'][0]['token'] ?? null;
                if (is_string($available)) $mediaReferences[$field] = $available;
            }
            $content = [];
            foreach ($contentFields as $field) {
                $content[$field] = $this->sampleText((string) $field, (string) ($context['sector'] ?? ''), $language);
            }
            $settings = $type === 'hero' ? ['min_height_px' => 620, 'mobile_min_height_px' => 420] : [];
            $sections[] = [
                'target_key' => (string) $target['target_key'],
                'kind' => $candidate ? 'update' : 'add',
                'type' => $type,
                'schema_version' => (int) ($target['schema_version'] ?? (\App\Core\SectionSchema::definition($type)['contract']['schema_version'] ?? 1)),
                'content' => $content,
                'settings' => $settings,
                'media_references' => $mediaReferences,
                'warnings' => ['El contenido incluye textos de ejemplo ficticios. Sustitúyelos por información aprobada antes de publicar.'],
            ];
        }

        return ['schema' => 1, 'identity_variants' => $variants, 'section_suggestions' => $sections];
    }

    public function name(): string { return 'mock'; }
    public function model(): string { return 'mock-visual-v1'; }
    public function estimateCost(array $context): float { return 0.0; }
    public function timeoutSeconds(): int { return 1; }

    private function sampleText(string $field, string $sector, string $language): string
    {
        $sector = trim(strip_tags($sector));
        return match ([$language, $field]) {
            ['en', 'h1'] => '[Fictional example] Add the name of your offer',
            ['en', 'subtitle'] => '[Fictional example] Describe your ' . ($sector ?: 'organization') . ' using verified information.',
            ['en', 'cta_text'] => 'Learn more',
            ['en', 'left_title'] => '[Fictional example] Present your offer',
            ['en', 'title'] => '[Fictional example] Describe this section',
            ['pt', 'h1'] => '[Exemplo fictício] Escreva o nome da sua proposta',
            ['pt', 'subtitle'] => '[Exemplo fictício] Descreva seu trabalho em ' . ($sector ?: 'sua organização') . ' com informações verificadas.',
            ['pt', 'cta_text'] => 'Saiba mais',
            ['pt', 'left_title'] => '[Exemplo fictício] Apresente sua proposta',
            ['pt', 'title'] => '[Exemplo fictício] Descreva esta seção',
            ['es', 'h1'] => '[Ejemplo ficticio] Escribe el nombre de tu propuesta',
            ['es', 'subtitle'] => '[Ejemplo ficticio] Describe tu actividad en ' . ($sector ?: 'tu organización') . ' con información verificada.',
            ['es', 'cta_text'] => 'Conocer más',
            ['es', 'left_title'] => '[Ejemplo ficticio] Presenta tu propuesta',
            ['es', 'title'] => '[Ejemplo ficticio] Describe esta sección',
            default => '[Ejemplo ficticio] Completa este contenido con información verificada.',
        };
    }
}
