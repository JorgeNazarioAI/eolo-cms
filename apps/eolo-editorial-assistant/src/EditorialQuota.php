<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

final class EditorialQuota
{
    public const DEFAULT_USER_DAILY = 20;
    public const DEFAULT_SITE_MONTHLY = 200;
    public const DEFAULT_SITE_BUDGET_USD = 0.0;
    public const MAX_SOURCE_CHARS = 20000;
    public const MAX_OUTPUT_CHARS = 20000;
    public const PROVIDER_TIMEOUT_SECONDS = 15;

    public static function permits(int $userToday, int $siteMonth, float $monthCostUsd, int $userLimit = self::DEFAULT_USER_DAILY, int $siteLimit = self::DEFAULT_SITE_MONTHLY, float $budgetUsd = self::DEFAULT_SITE_BUDGET_USD): bool
    {
        return $userToday < max(0, $userLimit)
            && $siteMonth < max(0, $siteLimit)
            && $monthCostUsd <= max(0.0, $budgetUsd);
    }
}
