<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

interface EditorialProviderInterface
{
    /** @return array{schema:int,fields:array<string,string>,needs_verification:list<string>} */
    public function propose(EditorialTask $task): array;

    public function name(): string;

    public function model(): string;

    public function estimateCost(EditorialTask $task): float;

    public function timeoutSeconds(): int;
}
