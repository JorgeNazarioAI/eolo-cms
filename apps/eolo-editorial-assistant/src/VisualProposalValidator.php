<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\BrandingPresenter;
use App\Core\SectionSchema;
use App\Services\DesignSystem;
use DomainException;

final class VisualProposalValidator
{
    private const COLOR_TOKENS = ['primary', 'secondary', 'accent', 'bg_body', 'bg_section', 'text_body', 'text_heading', 'link', 'btn_primary_bg', 'btn_primary_text'];

    public function validateProviderOutput(array $response, array $baseSnapshot, array $targets, array $authorizedMediaTokens = []): array
    {
        if (array_diff(array_keys($response), ['schema', 'identity_variants', 'section_suggestions'])
            || ($response['schema'] ?? null) !== 1
            || !is_array($response['identity_variants'] ?? null)
            || !is_array($response['section_suggestions'] ?? null)
            || count($response['identity_variants']) < 1 || count($response['identity_variants']) > 3
            || count($response['section_suggestions']) !== count($targets)) {
            throw new DomainException('El proveedor visual devolvió una estructura no admitida.');
        }

        $variants = [];
        $variantIds = [];
        foreach ($response['identity_variants'] as $variant) {
            if (!is_array($variant) || array_diff(array_keys($variant), ['id', 'label', 'changes', 'warnings'])
                || !is_string($variant['id'] ?? null) || !preg_match('/\A[a-z0-9_-]{1,32}\z/', $variant['id'])
                || in_array($variant['id'], $variantIds, true)
                || !is_string($variant['label'] ?? null) || mb_strlen($variant['label']) > 80
                || strip_tags($variant['label']) !== $variant['label']
                || !is_array($variant['changes'] ?? null) || !$variant['changes']
                || !is_array($variant['warnings'] ?? [])) {
                throw new DomainException('Una alternativa de identidad no cumple el contrato.');
            }
            $variantIds[] = $variant['id'];
            $changes = [];
            foreach ($variant['changes'] as $path => $value) {
                if (!is_string($path) || !$this->validIdentityValue($path, $value)) {
                    throw new DomainException('Una alternativa contiene un token visual no permitido: ' . (is_string($path) ? $path : 'sin nombre') . '.');
                }
                $changes[$path] = $value;
            }
            $warnings = $this->warnings($variant['warnings'] ?? []);
            $colors = (array) ($baseSnapshot['brand_colors'] ?? []);
            foreach ($changes as $path => $value) {
                if (str_starts_with($path, 'brand_colors.')) $colors[substr($path, strlen('brand_colors.'))] = $value;
            }
            foreach ([['text_body', 'bg_body'], ['text_heading', 'bg_section'], ['btn_primary_text', 'btn_primary_bg']] as [$foreground, $background]) {
                if (isset($colors[$foreground], $colors[$background])
                    && BrandingPresenter::contrast((string) $colors[$foreground], (string) $colors[$background]) < 4.5) {
                    $warnings[] = 'Revisión de contraste: ' . $foreground . ' sobre ' . $background . ' no alcanza 4.5:1.';
                }
            }
            if (isset($colors['primary']) && BrandingPresenter::contrast('#FFFFFF', (string) $colors['primary']) < 4.5) {
                $warnings[] = 'Revisión de contraste: el texto blanco de cabecera sobre primary no alcanza 4.5:1.';
            }
            $variants[] = [
                'id' => $variant['id'],
                'label' => trim(strip_tags($variant['label'])),
                'changes' => $changes,
                'warnings' => array_values(array_unique($warnings)),
            ];
        }

        $targetByKey = [];
        foreach ($targets as $target) $targetByKey[(string) $target['target_key']] = $target;
        $operations = [];
        $seenTargets = [];
        foreach ($response['section_suggestions'] as $suggestion) {
            if (!is_array($suggestion) || array_diff(array_keys($suggestion), ['target_key', 'kind', 'type', 'schema_version', 'content', 'settings', 'media_references', 'warnings'])) {
                throw new DomainException('La propuesta contiene una operación de página no admitida.');
            }
            $targetKey = is_string($suggestion['target_key'] ?? null) ? $suggestion['target_key'] : '';
            if (!isset($targetByKey[$targetKey]) || isset($seenTargets[$targetKey])) {
                throw new DomainException('La propuesta se refiere a una página no seleccionada.');
            }
            $target = $targetByKey[$targetKey];
            $candidate = $target['candidate'] ?? null;
            $expectedKind = is_array($candidate) ? 'update' : 'add';
            $expectedType = (string) $target['type'];
            if (($suggestion['kind'] ?? null) !== $expectedKind || ($suggestion['type'] ?? null) !== $expectedType
                || !is_int($suggestion['schema_version'] ?? null)
                || $suggestion['schema_version'] !== (int) ($candidate['schema_version'] ?? (SectionSchema::definition($expectedType)['contract']['schema_version'] ?? 1))
                || !is_array($suggestion['content'] ?? null) || !is_array($suggestion['settings'] ?? [])) {
                throw new DomainException('La propuesta de sección no coincide con el contrato registrado.');
            }
            $mediaFields = (array) (SectionSchema::definition($expectedType)['contract']['proposal_media_fields'] ?? []);
            $mediaReferences = $suggestion['media_references'] ?? [];
            if (!is_array($mediaReferences) || array_diff(array_keys($mediaReferences), $mediaFields)
                || array_intersect(array_keys((array) $suggestion['content']), $mediaFields)) {
                throw new DomainException('La propuesta contiene referencias de medios fuera del contrato.');
            }
            $contentSuggestion = $suggestion['content'];
            foreach ($mediaReferences as $field => $token) {
                if (!is_string($token) || !isset($authorizedMediaTokens[$token])) {
                    throw new DomainException('La propuesta usa un medio que no fue autorizado.');
                }
                $contentSuggestion[$field] = (int) $authorizedMediaTokens[$token];
            }
            [$content, $settings, $errors] = SectionSchema::validateProposal([
                'type' => $expectedType,
                'schema_version' => $suggestion['schema_version'],
                'content' => $contentSuggestion,
                'settings' => $suggestion['settings'] ?? [],
            ]);
            if ($errors) throw new DomainException('La sección requiere corrección: ' . reset($errors));
            $operations[] = [
                'id' => 'op_' . bin2hex(random_bytes(8)),
                'page_id' => (int) $target['id'],
                'page_title' => (string) $target['title'],
                'source_version' => (int) $target['version'],
                'kind' => $expectedKind,
                'type' => $expectedType,
                'schema_version' => $suggestion['schema_version'],
                'section_id' => $expectedKind === 'update' ? (int) $candidate['section_id'] : null,
                'before_content' => $expectedKind === 'update' ? (array) $candidate['before_content'] : [],
                'after_content' => $content,
                'before_settings' => $expectedKind === 'update' ? (array) $candidate['before_settings'] : [],
                'after_settings' => $settings,
                'warnings' => $this->warnings($suggestion['warnings'] ?? []),
            ];
            $seenTargets[$targetKey] = true;
        }

        return ['schema' => 1, 'identity_variants' => $variants, 'section_operations' => $operations];
    }

    public function validateOperation(array $operation): array
    {
        $definition = SectionSchema::definition((string) ($operation['type'] ?? ''));
        if (!$definition || !SectionSchema::isOffered((string) $operation['type'])) throw new DomainException('El tipo de sección ya no está registrado o activo.');
        $kind = $operation['kind'] ?? null;
        if (!in_array($kind, ['add', 'update'], true)) throw new DomainException('La operación de sección no está permitida.');
        $proposal = [
            'type' => $operation['type'],
            'schema_version' => $operation['schema_version'] ?? null,
            'content' => $operation['after_content'] ?? null,
            'settings' => $operation['after_settings'] ?? [],
        ];
        [$content, $settings, $errors] = SectionSchema::validateProposal($proposal);
        if ($errors) throw new DomainException('La propuesta de sección dejó de cumplir su contrato: ' . reset($errors));
        return ['content' => $content, 'settings' => $settings];
    }

    private function validIdentityValue(string $path, mixed $value): bool
    {
        if (!is_string($value) || mb_strlen($value) > 80 || strip_tags($value) !== $value) return false;
        if (preg_match('/\Abrand_colors\.([a-z_]+)\z/', $path, $m)) {
            return in_array($m[1], self::COLOR_TOKENS, true) && preg_match('/\A#[0-9A-Fa-f]{6}\z/', $value) === 1;
        }
        if (preg_match('/\Abrand_typography\.(font_heading|font_body|size_body|size_heading)\z/', $path, $m)) {
            $sanitized = BrandingPresenter::sanitizeTypography([$m[1] => $value]);
            return ($sanitized[$m[1]] ?? null) === $value;
        }
        if (preg_match('/\Abrand_design_tokens\.([a-z_]+)\z/', $path, $m)) {
            $sanitized = DesignSystem::sanitize([$m[1] => $value]);
            return ($sanitized[$m[1]] ?? null) === $value;
        }
        return false;
    }

    private function warnings(array $warnings): array
    {
        $clean = [];
        foreach (array_slice($warnings, 0, 12) as $warning) {
            if (!is_string($warning) || mb_strlen($warning) > 300 || strip_tags($warning) !== $warning) {
                throw new DomainException('La propuesta incluye una advertencia no válida.');
            }
            $clean[] = trim($warning);
        }
        return $clean;
    }
}
