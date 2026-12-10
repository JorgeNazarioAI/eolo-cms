<?php

declare(strict_types=1);

namespace App\Services;

final readonly class PagePublicationResult
{
    /**
     * @param array<string, mixed> $pageData Data sent to the existing page.saved hook
     * @param list<int> $affectedPageIds Pages that share a modified global block
     */
    public function __construct(
        public ?int $version = null,
        public ?string $status = null,
        public array $pageData = [],
        public array $affectedPageIds = [],
        public bool $conflict = false,
        public ?string $message = null,
        public int $errorCode = 500,
    ) {
    }
}
