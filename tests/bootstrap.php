<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

if (!defined('APPROOT')) {
    define('APPROOT', dirname(__DIR__));
}

// Runtime logging helper: classes log on failure paths and tests exercise
// some of them. Kept as a no-op so tests never write to storage/logs.
if (!function_exists('app_log')) {
    function app_log(string $message): void
    {
    }
}
