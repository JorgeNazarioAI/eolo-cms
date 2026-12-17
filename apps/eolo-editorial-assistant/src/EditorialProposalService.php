<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

final class EditorialProposalService
{
    public function __construct(
        private readonly EditorialProviderInterface $provider = new MockEditorialProvider(),
        private readonly EditorialResponseValidator $validator = new EditorialResponseValidator(),
    ) {}

    public function propose(EditorialTask $task): array
    {
        $proposal = $this->validator->validate($task, $this->provider->propose($task));
        return $proposal + [
            'provider' => $this->provider->name(),
            'model' => $this->provider->model(),
            'estimated_cost' => $this->estimatedCost($task),
            'timeout_seconds' => $this->provider->timeoutSeconds(),
        ];
    }

    public function estimatedCost(EditorialTask $task): float
    {
        return max(0.0, $this->provider->estimateCost($task));
    }
}
