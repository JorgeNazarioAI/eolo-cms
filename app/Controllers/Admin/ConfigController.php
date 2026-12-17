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
namespace App\Controllers\Admin;

use App\Models\SettingsModel;
use App\Models\UserModel;
use App\Core\LanguageService;
use App\Core\Database;

class ConfigController extends BaseAdminController
{
    private $settingsModel;

    public function __construct()
    {
        parent::__construct();
        $this->requireRole('CLIENT_ADMIN');
        $this->settingsModel = new SettingsModel();
    }

    public function index()
    {
        $general = $this->settingsModel->get('config_general') ?: (object)[
            'site_name' => SITENAME,
            'site_url' => URLROOT,
            'timezone' => 'America/Lima',
            'date_format' => 'd/m/Y',
            'time_format' => 'H:i'
        ];

        $lang_global = $this->settingsModel->get('config_language') ?: (object)[
            'default_lang' => 'es'
        ];

        // UI preferences of the current user
        $ui_prefs = json_decode($this->currentUser->ui_prefs) ?: (object)[
            'sidebar_collapsed_default' => false,
            'sidebar_remember_state' => true,
            'visual_density' => 'comfortable'
        ];

        $this->twig('admin/config/index', $this->adminLayoutData([
            'active_key'      => 'settings',
            'title'           => __('settings'),
            'general'         => $general,
            'lang_global'     => $lang_global,
            'ui_prefs'        => $ui_prefs,
            'available_langs' => LanguageService::getAvailableLanguages(),
            'user_lang'       => $_SESSION['user_lang'] ?? ($this->currentUser->language ?? 'es'),
            'timezones'       => \DateTimeZone::listIdentifiers(),
        ]));
    }

    public function updateGeneral()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $generalData = [
                'site_name' => htmlspecialchars(trim($_POST['site_name'])),
                'site_url' => htmlspecialchars(trim($_POST['site_url'])),
                'timezone' => htmlspecialchars(trim($_POST['timezone'])),
                'date_format' => htmlspecialchars(trim($_POST['date_format'])),
                'time_format' => htmlspecialchars(trim($_POST['time_format']))
            ];

            if ($this->settingsModel->set('config_general', $generalData)) {
                $this->auditModel->log($this->currentUser->id, 'UPDATE_CONFIG_GENERAL', 'settings');
                header('Location: ' . URLROOT . '/admin/config?success=1');
            } else {
                header('Location: ' . URLROOT . '/admin/config?error=1');
            }
            exit;
        }
    }

    public function updateLanguage()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $default_lang = $_POST['default_lang'] ?? 'es';
            $user_lang = $_POST['user_lang'] ?? $default_lang;

            if (!is_string($default_lang) || !LanguageService::isAvailable($default_lang)
                || !is_string($user_lang) || !LanguageService::isAvailable($user_lang)) {
                header('Location: ' . URLROOT . '/admin/config?error=language_invalid', true, 303);
                exit;
            }

            $pdo = Database::getInstance()->getPdo();
            $stage = 'global';
            try {
                $pdo->beginTransaction();
                if (!$this->settingsModel->set('config_language', ['default_lang' => $default_lang])) {
                    throw new \RuntimeException('global preference write failed');
                }
                $stage = 'user';
                if (!$this->userModel->updateLanguage($this->currentUser->id, $user_lang)) {
                    throw new \RuntimeException('user preference write failed');
                }
                if (!$pdo->commit()) throw new \RuntimeException('language preference commit failed');
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                app_log('[language preferences] save failed at ' . $stage . ': ' . $error->getCode());
                header('Location: ' . URLROOT . '/admin/config?error=language_' . $stage, true, 303);
                exit;
            }
            $_SESSION['user_lang'] = $user_lang;

            $this->auditModel->log($this->currentUser->id, 'UPDATE_CONFIG_LANGUAGE', 'users');
            header('Location: ' . URLROOT . '/admin/config?success=language', true, 303);
            exit;
        }
    }

    public function updateUI()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $uiData = [
                'sidebar_collapsed_default' => isset($_POST['sidebar_collapsed_default']),
                'sidebar_remember_state' => isset($_POST['sidebar_remember_state']),
                'visual_density' => $_POST['visual_density'] ?? 'comfortable'
            ];

            // Save to user profile
            if ($this->userModel->updateUIPrefs($this->currentUser->id, $uiData)) {
                $_SESSION['ui_prefs'] = json_encode($uiData);
                $this->auditModel->log($this->currentUser->id, 'UPDATE_CONFIG_UI', 'users');
                header('Location: ' . URLROOT . '/admin/config?success=1');
            } else {
                header('Location: ' . URLROOT . '/admin/config?error=1');
            }
            exit;
        }
    }

    public function exportTranslations()
    {
        $lang = $_GET['lang'] ?? 'es';
        if (!is_string($lang) || !LanguageService::isAvailable($lang)) {
            http_response_code(400);
            exit;
        }
        $coreFile = APPROOT . "/app/Languages/{$lang}.json";
        $customFile = APPROOT . "/storage/languages/{$lang}.json";
        
        $data = [];
        if (file_exists($coreFile)) {
            $data = array_merge($data, json_decode(file_get_contents($coreFile), true) ?: []);
        }
        if (file_exists($customFile)) {
            $data = array_merge($data, json_decode(file_get_contents($customFile), true) ?: []);
        }

        if (empty($data)) die("Language source files not found");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="translations_' . $lang . '.csv"');

        $output = fopen('php://output', 'w');
        // Add UTF-8 BOM for Excel compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['Key', 'Translation']);
        foreach ($data as $k => $v) {
            fputcsv($output, [$k, $v]);
        }
        fclose($output);
        exit;
    }

    public function importTranslations()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
            $lang = $_POST['lang'] ?? 'es';
            if (!is_string($lang) || !LanguageService::isAvailable($lang)) {
                header('Location: ' . URLROOT . '/admin/config?error=language_invalid', true, 303);
                exit;
            }
            $file = $_FILES['csv_file']['tmp_name'];
            if (!is_uploaded_file($file)) die("Invalid upload");

            $handle = fopen($file, 'r');
            $translations = [];

            // Detect BOM and skip it
            $bom = fread($handle, 3);
            if ($bom != chr(0xEF).chr(0xBB).chr(0xBF)) {
                rewind($handle);
            }

            // Skip header
            fgetcsv($handle);

            while (($row = fgetcsv($handle)) !== FALSE) {
                if (isset($row[0])) {
                    $translations[$row[0]] = $row[1] ?? '';
                }
            }
            fclose($handle);

            if (!empty($translations)) {
                $storageDir = APPROOT . "/storage/languages";
                if (!is_dir($storageDir)) {
                    mkdir($storageDir, 0755, true);
                }
                file_put_contents($storageDir . "/{$lang}.json", json_encode($translations, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $this->auditModel->log($this->currentUser->id, 'IMPORT_TRANSLATIONS', 'config', null, ['lang' => $lang]);
            }

            header('Location: ' . URLROOT . '/admin/config?success=1');
            exit;
        }
    }

    public function downloadTemplate()
    {
        // Template is essentially the ES version but with a clear name
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="translation_template.csv"');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['Key', 'Translation']);
        
        $source = APPROOT . "/app/Languages/es.json";
        $data = json_decode(file_get_contents($source), true);
        
        foreach ($data as $k => $v) {
            fputcsv($output, [$k, '']);
        }
        fclose($output);
        exit;
    }

    public function restoreTranslations()
    {
        $this->requirePost();
        $lang = $_POST['lang'] ?? 'es';
        if (!is_string($lang) || !LanguageService::isAvailable($lang)) {
            header('Location: ' . URLROOT . '/admin/config?error=language_invalid', true, 303);
            exit;
        }
        $this->auditModel->log($this->currentUser->id, 'RESTORE_TRANSLATIONS', 'config', null, ['lang' => $lang]);
        header('Location: ' . URLROOT . '/admin/config?success=1');
        exit;
    }
}
