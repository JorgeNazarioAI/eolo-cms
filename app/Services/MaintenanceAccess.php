<?php
declare(strict_types=1);

namespace App\Services;

final class MaintenanceAccess
{
    private const COLORS = ['bg_color' => '#1c2234', 'title_color' => '#d4752f', 'text_color' => '#ffffff'];

    /** Safe settings shared by the administration and public maintenance views. */
    public static function view(mixed $settings): array
    {
        $view = [
            'enabled' => (bool) ($settings->enabled ?? false),
            'message' => htmlspecialchars_decode(
                (string) ($settings->message ?? 'Nuestro sitio web se encuentra actualmente en mantenimiento. Pronto estaremos de vuelta.'),
                ENT_QUOTES
            ),
        ];
        foreach (self::COLORS as $field => $default) {
            $value = $settings->{$field} ?? '';
            $view[$field] = is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/D', $value)
                ? strtolower($value) : $default;
        }
        return $view;
    }

    public static function stamp(mixed $settings): ?string
    {
        $user = $settings->bypass_user ?? '';
        $credential = $settings->bypass_hash ?? $settings->bypass_pass ?? '';
        if (!is_string($user) || $user === '' || !is_string($credential) || $credential === '') {
            return null;
        }
        return hash('sha256', json_encode([$user, $credential], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
    }

    public static function matches(object $settings, string $user, string $password): bool
    {
        if (self::stamp($settings) === null || strlen($password) > 4096 || !hash_equals($settings->bypass_user, $user)) {
            return false;
        }
        if (isset($settings->bypass_hash)) {
            return strlen($password) <= 72 && password_verify($password, $settings->bypass_hash);
        }
        return hash_equals($settings->bypass_pass, $password);
    }
}
