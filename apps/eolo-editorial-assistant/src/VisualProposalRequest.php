<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use DomainException;

final readonly class VisualProposalRequest
{
    private const LANGUAGES = ['es', 'en', 'pt'];
    private const TONES = ['neutral', 'formal', 'warm', 'direct'];

    private function __construct(
        public string $sector,
        public string $objective,
        public string $audience,
        public string $language,
        public string $tone,
        public array $pageIds,
        public array $sectionTypes,
        public string $brandConstraints,
        public array $mediaIds,
        public ?int $logoMediaId,
    ) {}

    public static function fromArray(array $input): self
    {
        $sector = self::text($input, 'sector', 120);
        $objective = self::text($input, 'objective', 500);
        $audience = self::text($input, 'audience', 240);
        $constraints = self::text($input, 'brand_constraints', 500);
        $language = self::text($input, 'language', 2, 'es');
        $tone = self::text($input, 'tone', 16, 'neutral');
        $pageIds = self::ids($input['page_ids'] ?? [], 3, 'Selecciona entre una y tres páginas.');
        $sectionTypes = self::sectionTypes($input['section_types'] ?? []);
        $mediaIds = self::ids($input['media_ids'] ?? [], 8, 'Selecciona hasta ocho recursos de medios.', true);
        $logoRaw = $input['logo_media_id'] ?? '';
        $logo = $logoRaw === '' ? null : filter_var($logoRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (trim($sector) === '' || trim($objective) === '' || !in_array($language, self::LANGUAGES, true)
            || !in_array($tone, self::TONES, true) || ($logoRaw !== '' && $logo === false)) {
            throw new DomainException('Completa el sector y el objetivo, y revisa el idioma, tono y recursos elegidos.');
        }
        if (array_sum(array_map('mb_strlen', [$sector, $objective, $audience, $constraints])) > 1200) {
            throw new DomainException('El encargo supera el tamaño permitido.');
        }
        if ($logo !== null && !in_array((int) $logo, $mediaIds, true)) {
            throw new DomainException('El logo debe estar incluido entre los medios autorizados.');
        }
        return new self(trim(strip_tags($sector)), trim(strip_tags($objective)), trim(strip_tags($audience)), $language, $tone,
            $pageIds, $sectionTypes, trim(strip_tags($constraints)), $mediaIds, $logo === false ? null : ($logo === null ? null : (int) $logo));
    }

    public function providerContext(): array
    {
        return [
            'sector' => $this->sector,
            'objective' => $this->objective,
            'audience' => $this->audience,
            'language' => $this->language,
            'tone' => $this->tone,
            'brand_constraints' => $this->brandConstraints,
        ];
    }

    public function inputLength(): int
    {
        return array_sum(array_map('mb_strlen', [$this->sector, $this->objective, $this->audience, $this->brandConstraints]));
    }

    private static function ids(mixed $raw, int $max, string $error, bool $allowEmpty = false): array
    {
        if (!is_array($raw) || count($raw) > $max) throw new DomainException($error);
        $ids = [];
        foreach ($raw as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) throw new DomainException($error);
            $ids[] = (int) $id;
        }
        $ids = array_values(array_unique($ids));
        if ((!$ids && !$allowEmpty) || count($ids) > $max) throw new DomainException($error);
        return $ids;
    }

    private static function sectionTypes(mixed $raw): array
    {
        if (!is_array($raw) || count($raw) < 1 || count($raw) > 3) {
            throw new DomainException('Elige entre uno y tres tipos de sección.');
        }
        $types = [];
        foreach ($raw as $type) {
            if (!is_string($type) || !\App\Core\SectionSchema::isOffered($type)) {
                throw new DomainException('Un tipo de sección ya no está registrado o activo.');
            }
            $definition = \App\Core\SectionSchema::definition($type);
            if (!$definition || empty($definition['contract']['proposal_text_fields'])) {
                throw new DomainException('Ese tipo de sección no admite propuestas de texto.');
            }
            $types[] = $type;
        }
        return array_values(array_unique($types));
    }

    private static function text(array $input, string $key, int $max, string $default = ''): string
    {
        $value = $input[$key] ?? $default;
        if (!is_string($value) || mb_strlen($value) > $max) throw new DomainException('El campo ' . $key . ' supera el límite permitido.');
        return $value;
    }
}
