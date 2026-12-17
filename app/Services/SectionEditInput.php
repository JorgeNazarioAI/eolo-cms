<?php

declare(strict_types=1);

namespace App\Services;

final readonly class SectionEditInput
{
    /**
     * @param array<string, mixed> $content Fields submitted for the stored block type
     * @param array<string, mixed> $settings Visual and behavioral settings
     */
    public function __construct(
        public int $pageId,
        public int $sectionId,
        public int $authorId,
        public int $expectedVersion,
        public array $content,
        public array $settings,
        public string $scope,
        public ?string $revisionKind = null,
    ) {
    }
}
