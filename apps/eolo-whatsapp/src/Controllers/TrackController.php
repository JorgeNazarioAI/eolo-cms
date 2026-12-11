<?php
namespace App\Apps\EoloWhatsApp\Controllers;

use App\Core\Controller;
use App\Apps\EoloWhatsApp\ClickModel;

/**
 * Public click-tracking endpoint for the WhatsApp button. Hit via navigator
 * .sendBeacon() / fetch() when a visitor opens the chat. Records the referring
 * path only (no personal data) and replies 204.
 */
class TrackController extends Controller
{
    public function hit(): void
    {
        // Derive the page path from the referer so the dashboard can break down
        // clicks per page. Falls back to '/'.
        $path = '/';
        $ref  = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref !== '') {
            $p = parse_url($ref, PHP_URL_PATH) ?: '/';
            // Strip the app's base path so paths read cleanly.
            $base = parse_url(URLROOT, PHP_URL_PATH) ?: '';
            if ($base !== '' && str_starts_with($p, $base)) {
                $p = substr($p, strlen($base));
            }
            $path = '/' . ltrim($p, '/');
        }

        try {
            ClickModel::record($path);
        } catch (\Throwable $e) {
            // Never let analytics break the user's click.
        }

        http_response_code(204);
    }
}
