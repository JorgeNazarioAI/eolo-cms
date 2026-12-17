<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

interface VisualProposalProviderInterface
{
    /** Receives only the confirmed brief, opaque targets, field names and optional local logo palette. */
    public function propose(array $context, array $targets, array $logoPalette = []): array;

    public function name(): string;

    public function model(): string;

    public function estimateCost(array $context): float;

    public function timeoutSeconds(): int;
}
