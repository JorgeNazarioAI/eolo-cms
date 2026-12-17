<?php
/**
 * Eolo Web CMS — Sistema de Gestión de Contenidos Propietario
 *
 * @package    EoloWeb
 * @author     Eolo Hosting <soporte@eolohosting.com>
 * @copyright  Copyright (c) 2026 Eolo Hosting (https://eolohosting.com)
 * @license    Licencia Comercial Eolo Hosting. Todos los derechos reservados.
 *
 * Queda prohibida la reproducción, copia, distribución, modificación, reventa
 * o explotación no autorizada de este código fuente o sus partes, por cualquier
 * medio, sin el consentimiento expreso y por escrito de Eolo Hosting.
 */
namespace App\Core;

class LanguageService
{
    private static $translations = [];
    private static $currentLang = 'es';
    private static $fallbackLang = 'es';

    public static function init($lang = 'es')
    {
        $available = self::getAvailableLanguages();
        $lang = is_string($lang) && array_key_exists($lang, $available) ? $lang : self::$fallbackLang;
        self::$translations = [];
        self::$currentLang = $lang;
        self::loadTranslations($lang);
        if ($lang !== self::$fallbackLang) {
            self::loadTranslations(self::$fallbackLang, true);
        }
    }

    private static function loadTranslations($lang, $isFallback = false)
    {
        $coreFile = APPROOT . "/app/Languages/{$lang}.json";
        $customFile = APPROOT . "/storage/languages/{$lang}.json";
        
        $data = [];
        
        // 1. Cargar archivo base (Core)
        if (file_exists($coreFile)) {
            $coreData = json_decode(file_get_contents($coreFile), true) ?: [];
            $data = array_merge($data, $coreData);
        }
        
        // 2. Cargar archivo personalizado (Storage) - Sobrescribe al Core
        if (file_exists($customFile)) {
            $customData = json_decode(file_get_contents($customFile), true) ?: [];
            $data = array_merge($data, $customData);
        }

        if (!empty($data)) {
            if ($isFallback) {
                // Solo rellenar las llaves que faltan
                self::$translations = array_merge($data, self::$translations);
            } else {
                self::$translations = array_merge(self::$translations, $data);
            }
        }
    }

    public static function translate($key)
    {
        return self::$translations[$key] ?? $key;
    }

    public static function getCurrentLang()
    {
        return self::$currentLang;
    }

    /**
     * Resolve the site-wide default language from the CMS settings
     * (config_language.default_lang). Single source of truth used by the
     * bootstrap (index.php) and by login so the two never drift apart.
     * Falls back to the built-in fallback language if settings are missing
     * or the DB is unavailable (clean install / migration in progress).
     */
    public static function resolveDefault(): string
    {
        try {
            $cfg = (new \App\Models\SettingsModel())->get('config_language');
            $lang = $cfg->default_lang ?? null;
            return is_string($lang) && $lang !== '' ? $lang : self::$fallbackLang;
        } catch (\Throwable $e) {
            return self::$fallbackLang;
        }
    }

    public static function getAvailableLanguages()
    {
        return [
            'es' => 'Español',
            'en' => 'English',
            'pt' => 'Português'
        ];
    }

    public static function isAvailable(string $lang): bool
    {
        return array_key_exists($lang, self::getAvailableLanguages());
    }
}
