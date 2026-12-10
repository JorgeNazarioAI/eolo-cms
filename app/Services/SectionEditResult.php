<?php

declare(strict_types=1);

namespace App\Services;

final readonly class SectionEditResult
{
    /** @param array<string, string> $errors */
    public function __construct(
        public ?int $version = null,
        public ?string $message = null,
        public bool $conflict = false,
        public int $errorCode = 500,
        public array $errors = [],
        public ?string $label = null,
        public bool $isGlobal = false,
        public bool $refreshForm = false,
    ) {
    }
}
