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

/**
 * Diccionario e i18n standalone del instalador. No usa app/Languages ni el
 * __()/t() del framework a propósito: el instalador corre antes de que exista
 * config/config.php y no bootea el framework (ver el autoloader fallback del
 * Paso 6 en index.php), así que necesita su propio mecanismo autosuficiente.
 */

/** Único listado de idiomas soportados — fuente de verdad reutilizada por index.php. */
function eoloInstallerLangs(): array
{
    return ['es' => 'Español', 'en' => 'English', 'pt' => 'Português'];
}

/**
 * Idioma activo, siempre validado contra eoloInstallerLangs() antes de usarse
 * como clave del diccionario — nunca se confía directamente en el valor de
 * sesión (mismo criterio que friendlyDbError()/dbAttemptAllowed() en index.php).
 */
function eoloCurrentLang(): string
{
    $langs = eoloInstallerLangs();
    $lang  = $_SESSION['default_lang'] ?? 'es';
    return isset($langs[$lang]) ? $lang : 'es';
}

function __t(string $key, array $args = []): string
{
    static $dict = null;
    if ($dict === null) {
        $dict = eoloInstallerDictionary();
    }
    $lang     = eoloCurrentLang();
    $template = $dict[$lang][$key] ?? $dict['es'][$key] ?? $key;
    return $args ? vsprintf($template, $args) : $template;
}

function eoloInstallerDictionary(): array
{
    return [
        'es' => [
            'app_title'   => 'Eolo CMS · Instalador',
            'app_tagline' => 'CMS · Asistente de instalación',

            'step_lang'         => 'Idioma',
            'step_requirements' => 'Requisitos',
            'step_db'           => 'Base de Datos',
            'step_settings'     => 'Ajustes',
            'step_admin'        => 'Administrador',
            'step_confirm'      => 'Confirmar',
            'step_done'         => '¡Listo!',
            'bundled_apps_notice' => 'Apps propias instaladas: %d. Apps con errores de instalación: %d. Las Apps instaladas quedan inactivas hasta que un administrador las active.',
            'bundled_apps_unavailable' => 'La instalación del CMS terminó, pero no se pudo completar el registro automático de Apps. Revisa el registro del servidor antes de activarlas.',

            'lang_heading' => 'Elige tu idioma',
            'lang_lead'    => 'Podrás cambiarlo más adelante desde el Paso de Ajustes.',

            'welcome_heading' => 'Bienvenido 👋',
            'welcome_lead'    => 'Asistente de instalación para hosting Apache / cPanel.',
            'session_test_ok'   => 'EXITOSA (%s)',
            'session_test_fail' => 'FALLIDA — revisa permisos de la carpeta de sesiones',

            'requirements_heading' => 'Requisitos del sistema',
            'badge_ok'       => 'OK',
            'badge_fail'     => 'Falta',
            'badge_optional' => 'Opcional',
            'btn_start'                 => 'Comenzar Configuración',
            'btn_missing_requirements'  => 'Faltan requisitos obligatorios',
            'btn_test_session'          => '🔄 Probar si las sesiones funcionan en este hosting',

            'db_heading' => 'Base de Datos 🛢️',
            'db_lead'    => 'Ingresa los datos de tu base de datos MySQL (cPanel).',
            'db_label_host' => 'Host',
            'db_label_name' => 'Nombre de la Base de Datos',
            'db_label_user' => 'Usuario',
            'db_label_pass' => 'Contraseña',
            'btn_db_next'   => 'Probar Conexión & Siguiente',

            'settings_heading' => 'Ajustes 🎨',
            'settings_lead'    => 'Define la URL, el idioma inicial y la identidad visual.',
            'settings_label_url'  => 'URL de la Aplicación',
            'settings_url_hint'   => 'Ejemplo: https://tu-dominio.com (sin / al final)',
            'settings_label_lang' => 'Idioma inicial del CMS',
            'settings_site_name'  => 'Nombre del sitio',
            'settings_heading_brand' => 'Identidad visual',
            'color_primary'   => 'Primario',
            'color_secondary' => 'Secundario',
            'color_accent'    => 'Acento',
            'preview_brand'        => 'Tu Marca',
            'preview_menu_home'    => 'Inicio',
            'preview_menu_about'   => 'Nosotros',
            'preview_menu_contact' => 'Contacto',
            'preview_title' => 'Título de ejemplo',
            'preview_text'  => 'Así se verán tus colores en el sitio.',
            'preview_btn_primary' => 'Acción principal',
            'preview_btn_accent'  => 'Acento',
            'settings_colors_hint' => 'Los 22 tokens de color restantes se generan automáticamente y de forma armonizada.',
            'btn_next' => 'Siguiente',

            'admin_heading' => 'Administrador 👤',
            'admin_lead'    => 'Crea tu usuario inicial (Super Admin).',
            'admin_label_name'  => 'Nombre Completo',
            'admin_label_email' => 'Correo Electrónico',
            'admin_label_pass'  => 'Contraseña',

            'confirm_heading' => 'Confirmar 🏁',
            'confirm_lead'    => 'Revisa el resumen antes de instalar.',
            'confirm_db'      => 'Base de datos',
            'confirm_url'     => 'URL',
            'confirm_lang'    => 'Idioma',
            'confirm_admin'   => 'Administrador',
            'confirm_colors'  => 'Colores',
            'terms_text' => 'Acepto la <strong>Política de Uso del CMS Eolo Web</strong>, creado por '
                . '<strong>Eolo Hosting</strong> (<a href="https://eolohosting.com" target="_blank" rel="noopener noreferrer">eolohosting.com</a>) '
                . 'y <strong>Jorge Nazario AI</strong>. El texto completo de la licencia está incluido '
                . 'en el archivo <code>LICENSE</code> de esta instalación.',
            'btn_install' => '¡Instalar Ahora!',

            'done_heading' => '¡Instalación Exitosa! 🎉',
            'done_lead'    => 'La plataforma Eolo CMS ha sido configurada.',
            'done_alert'   => '<strong>Configuración completada.</strong><br>'
                . 'El instalador quedó desactivado automáticamente: ya no responde '
                . '(devuelve 404) desde esta misma petición. No hace falta borrar '
                . 'ninguna carpeta manualmente.',
            'btn_view_site'   => 'Ver Web',
            'btn_admin_panel' => 'Panel Admin',

            'error_csrf'            => 'Tu sesión expiró o la petición no es válida. Recarga la página e inténtalo de nuevo.',
            'error_rate_limit'      => 'Demasiados intentos de conexión seguidos. Espera un par de minutos e inténtalo de nuevo.',
            'error_db_prefix'       => 'Error de conexión: %s',
            'db_err_wrong_creds'    => 'Usuario o contraseña incorrectos.',
            'db_err_unknown_db'     => 'La base de datos indicada no existe. Verifica el nombre.',
            'db_err_unreachable'    => 'No se pudo conectar al host. Verifica el nombre/IP y que el servicio MySQL esté activo.',
            'db_err_generic'        => 'No se pudo conectar a la base de datos. Verifica los datos e inténtalo de nuevo.',
            'error_admin_details' => 'Introduce un nombre, un correo válido y una contraseña de al menos 10 caracteres (máximo 72 bytes).',
            'error_terms_required'  => 'Debes aceptar la Política de Uso del CMS para continuar con la instalación.',
            'error_session_lost'    => 'Error crítico: los datos de la sesión se perdieron. Reinicia el proceso desde el paso 1.',
            'error_install_failed'  => 'No se pudo completar la instalación. Revisa el registro de errores de PHP.',
            'error_db_not_empty'    => 'La base de datos ya contiene tablas. Usa una base de datos nueva y vacía.',

            'req_php_label'      => 'PHP >= 8.3',
            'req_php_desc'       => 'Versión detectada: %s',
            'req_package_signature_label' => 'Firma del instalador',
            'req_package_signature_desc'  => 'Verifica los archivos. Si falla, vuelve a extraer el ZIP original.',
            'req_pdo_label'      => 'Extensión PDO MySQL',
            'req_pdo_desc'       => 'Necesaria para conectar y guardar datos en MySQL.',
            'req_mbstring_label' => 'Extensión MBString',
            'req_mbstring_desc'  => 'Manejo correcto de acentos y caracteres UTF-8.',
            'req_openssl_label'  => 'Extensión OpenSSL',
            'req_openssl_desc'   => 'Cifrado seguro de contraseñas y tokens.',
            'req_json_label'     => 'Extensión JSON',
            'req_json_desc'      => 'Lectura/escritura de settings y contenidos del CMS.',
            'req_gd_label'       => 'Extensión GD',
            'req_gd_desc'        => 'Procesamiento y redimensionado de imágenes.',
            'req_zip_label'      => 'Extensión Zip',
            'req_zip_desc'       => 'Importación/exportación de paquetes y respaldos.',
            'req_core_extensions_label' => 'Extensiones Fileinfo y Sodium',
            'req_core_extensions_desc'  => 'Detección de tipos de archivo y operaciones criptográficas.',
            'req_config_label'   => 'Escritura en config/ y eolo-setup/',
            'req_config_desc'    => 'Se guardan la configuración y el bloqueo del instalador.',
            'req_storage_label'  => 'Carpeta storage/ escribible',
            'req_storage_desc'   => 'Cachés, logs e idiomas personalizados.',
            'req_uploads_label'  => 'Carpeta uploads/ escribible',
            'req_uploads_desc'   => 'Imágenes y archivos subidos desde el panel.',
            'req_langs_label'    => 'Carpeta app/Languages escribible',
            'req_langs_desc'     => 'Traducciones del CMS (es / en / pt).',
            'req_sessions_label' => 'Sesiones PHP',
            'req_sessions_desc'  => 'El asistente guarda el progreso entre pasos.',
            'req_ioncube_label'  => 'ionCube Loader',
            'req_ioncube_desc'   => 'Este paquete distribuye el código cifrado; sin este loader el CMS no puede ejecutarse.',
        ],

        'en' => [
            'app_title'   => 'Eolo CMS · Installer',
            'app_tagline' => 'CMS · Installation Wizard',

            'step_lang'         => 'Language',
            'step_requirements' => 'Requirements',
            'step_db'           => 'Database',
            'step_settings'     => 'Settings',
            'step_admin'        => 'Admin',
            'step_confirm'      => 'Confirm',
            'step_done'         => 'Done!',
            'bundled_apps_notice' => 'First-party Apps installed: %d. Apps with installation errors: %d. Installed Apps remain inactive until an administrator activates them.',
            'bundled_apps_unavailable' => 'CMS installation finished, but automatic App registration could not be completed. Check the server log before activating Apps.',

            'lang_heading' => 'Choose your language',
            'lang_lead'    => 'You can change it later in the Settings step.',

            'welcome_heading' => 'Welcome 👋',
            'welcome_lead'    => 'Installation wizard for Apache / cPanel hosting.',
            'session_test_ok'   => 'SUCCESSFUL (%s)',
            'session_test_fail' => 'FAILED — check the session folder permissions',

            'requirements_heading' => 'System requirements',
            'badge_ok'       => 'OK',
            'badge_fail'     => 'Missing',
            'badge_optional' => 'Optional',
            'btn_start'                 => 'Start Setup',
            'btn_missing_requirements'  => 'Missing required requirements',
            'btn_test_session'          => '🔄 Test whether sessions work on this hosting',

            'db_heading' => 'Database 🛢️',
            'db_lead'    => 'Enter your MySQL database details (cPanel).',
            'db_label_host' => 'Host',
            'db_label_name' => 'Database Name',
            'db_label_user' => 'User',
            'db_label_pass' => 'Password',
            'btn_db_next'   => 'Test Connection & Next',

            'settings_heading' => 'Settings 🎨',
            'settings_lead'    => 'Set the URL, initial language, and brand identity.',
            'settings_label_url'  => 'Application URL',
            'settings_url_hint'   => 'Example: https://your-domain.com (no trailing /)',
            'settings_label_lang' => 'Initial CMS language',
            'settings_site_name'  => 'Site name',
            'settings_heading_brand' => 'Brand identity',
            'color_primary'   => 'Primary',
            'color_secondary' => 'Secondary',
            'color_accent'    => 'Accent',
            'preview_brand'        => 'Your Brand',
            'preview_menu_home'    => 'Home',
            'preview_menu_about'   => 'About',
            'preview_menu_contact' => 'Contact',
            'preview_title' => 'Example title',
            'preview_text'  => 'This is how your colors will look on the site.',
            'preview_btn_primary' => 'Primary action',
            'preview_btn_accent'  => 'Accent',
            'settings_colors_hint' => 'The remaining 22 color tokens are generated automatically in a harmonized way.',
            'btn_next' => 'Next',

            'admin_heading' => 'Admin 👤',
            'admin_lead'    => 'Create your initial user (Super Admin).',
            'admin_label_name'  => 'Full Name',
            'admin_label_email' => 'Email',
            'admin_label_pass'  => 'Password',

            'confirm_heading' => 'Confirm 🏁',
            'confirm_lead'    => 'Review the summary before installing.',
            'confirm_db'      => 'Database',
            'confirm_url'     => 'URL',
            'confirm_lang'    => 'Language',
            'confirm_admin'   => 'Admin',
            'confirm_colors'  => 'Colors',
            'terms_text' => 'I accept the <strong>Eolo Web CMS Usage Policy</strong>, created by '
                . '<strong>Eolo Hosting</strong> (<a href="https://eolohosting.com" target="_blank" rel="noopener noreferrer">eolohosting.com</a>) '
                . 'and <strong>Jorge Nazario AI</strong>. The full license text is included '
                . 'in the <code>LICENSE</code> file of this installation.',
            'btn_install' => 'Install Now!',

            'done_heading' => 'Installation Successful! 🎉',
            'done_lead'    => 'The Eolo CMS platform has been configured.',
            'done_alert'   => '<strong>Setup complete.</strong><br>'
                . 'The installer was automatically disabled: it no longer responds '
                . '(returns 404) as of this same request. No need to manually delete '
                . 'any folder.',
            'btn_view_site'   => 'View Site',
            'btn_admin_panel' => 'Admin Panel',

            'error_csrf'            => 'Your session expired or the request is invalid. Reload the page and try again.',
            'error_rate_limit'      => 'Too many connection attempts in a row. Wait a couple of minutes and try again.',
            'error_db_prefix'       => 'Connection error: %s',
            'db_err_wrong_creds'    => 'Wrong username or password.',
            'db_err_unknown_db'     => 'The given database does not exist. Check the name.',
            'db_err_unreachable'    => 'Could not connect to the host. Check the name/IP and that MySQL is running.',
            'db_err_generic'        => 'Could not connect to the database. Check the details and try again.',
            'error_admin_details' => 'Enter a name, a valid email and a password of at least 10 characters (maximum 72 bytes).',
            'error_terms_required'  => 'You must accept the CMS Usage Policy to continue with the installation.',
            'error_session_lost'    => 'Critical error: the session data was lost. Restart the process from step 1.',
            'error_install_failed'  => 'Installation could not be completed. Check the PHP error log.',
            'error_db_not_empty'    => 'The database already contains tables. Use a new, empty database.',

            'req_php_label'      => 'PHP >= 8.3',
            'req_php_desc'       => 'Detected version: %s',
            'req_package_signature_label' => 'Installer signature',
            'req_package_signature_desc'  => 'Verifies the package files. If it fails, extract the original ZIP again.',
            'req_pdo_label'      => 'PDO MySQL extension',
            'req_pdo_desc'       => 'Needed to connect to and store data in MySQL.',
            'req_mbstring_label' => 'MBString extension',
            'req_mbstring_desc'  => 'Correct handling of accents and UTF-8 characters.',
            'req_openssl_label'  => 'OpenSSL extension',
            'req_openssl_desc'   => 'Secure encryption of passwords and tokens.',
            'req_json_label'     => 'JSON extension',
            'req_json_desc'      => 'Reading/writing CMS settings and content.',
            'req_gd_label'       => 'GD extension',
            'req_gd_desc'        => 'Image processing and resizing.',
            'req_zip_label'      => 'Zip extension',
            'req_zip_desc'       => 'Import/export of packages and backups.',
            'req_core_extensions_label' => 'Fileinfo and Sodium extensions',
            'req_core_extensions_desc'  => 'File type detection and cryptographic operations.',
            'req_config_label'   => 'Writable config/ and eolo-setup/ folders',
            'req_config_desc'    => 'The configuration and installer lock are saved here.',
            'req_storage_label'  => 'storage/ folder writable',
            'req_storage_desc'   => 'Caches, logs and custom languages.',
            'req_uploads_label'  => 'uploads/ folder writable',
            'req_uploads_desc'   => 'Images and files uploaded from the panel.',
            'req_langs_label'    => 'app/Languages folder writable',
            'req_langs_desc'     => 'CMS translations (es / en / pt).',
            'req_sessions_label' => 'PHP Sessions',
            'req_sessions_desc'  => 'The wizard saves progress between steps.',
            'req_ioncube_label'  => 'ionCube Loader',
            'req_ioncube_desc'   => 'This package ships encoded code; without this loader the CMS cannot run.',
        ],

        'pt' => [
            'app_title'   => 'Eolo CMS · Instalador',
            'app_tagline' => 'CMS · Assistente de instalação',

            'step_lang'         => 'Idioma',
            'step_requirements' => 'Requisitos',
            'step_db'           => 'Banco de Dados',
            'step_settings'     => 'Configurações',
            'step_admin'        => 'Administrador',
            'step_confirm'      => 'Confirmar',
            'step_done'         => 'Pronto!',
            'bundled_apps_notice' => 'Apps próprias instaladas: %d. Apps com erros de instalação: %d. As Apps instaladas permanecem inativas até que um administrador as ative.',
            'bundled_apps_unavailable' => 'A instalação do CMS foi concluída, mas não foi possível registrar as Apps automaticamente. Verifique o log do servidor antes de ativá-las.',

            'lang_heading' => 'Escolha seu idioma',
            'lang_lead'    => 'Você pode alterá-lo depois na etapa de Configurações.',

            'welcome_heading' => 'Bem-vindo 👋',
            'welcome_lead'    => 'Assistente de instalação para hospedagem Apache / cPanel.',
            'session_test_ok'   => 'BEM-SUCEDIDA (%s)',
            'session_test_fail' => 'FALHOU — verifique as permissões da pasta de sessões',

            'requirements_heading' => 'Requisitos do sistema',
            'badge_ok'       => 'OK',
            'badge_fail'     => 'Faltando',
            'badge_optional' => 'Opcional',
            'btn_start'                 => 'Iniciar Configuração',
            'btn_missing_requirements'  => 'Faltam requisitos obrigatórios',
            'btn_test_session'          => '🔄 Testar se as sessões funcionam nesta hospedagem',

            'db_heading' => 'Banco de Dados 🛢️',
            'db_lead'    => 'Informe os dados do seu banco MySQL (cPanel).',
            'db_label_host' => 'Host',
            'db_label_name' => 'Nome do Banco de Dados',
            'db_label_user' => 'Usuário',
            'db_label_pass' => 'Senha',
            'btn_db_next'   => 'Testar Conexão & Avançar',

            'settings_heading' => 'Configurações 🎨',
            'settings_lead'    => 'Defina a URL, o idioma inicial e a identidade visual.',
            'settings_label_url'  => 'URL da Aplicação',
            'settings_url_hint'   => 'Exemplo: https://seu-dominio.com (sem / no final)',
            'settings_label_lang' => 'Idioma inicial do CMS',
            'settings_site_name'  => 'Nome do site',
            'settings_heading_brand' => 'Identidade visual',
            'color_primary'   => 'Primária',
            'color_secondary' => 'Secundária',
            'color_accent'    => 'Destaque',
            'preview_brand'        => 'Sua Marca',
            'preview_menu_home'    => 'Início',
            'preview_menu_about'   => 'Sobre',
            'preview_menu_contact' => 'Contato',
            'preview_title' => 'Título de exemplo',
            'preview_text'  => 'É assim que suas cores vão aparecer no site.',
            'preview_btn_primary' => 'Ação principal',
            'preview_btn_accent'  => 'Destaque',
            'settings_colors_hint' => 'Os 22 tokens de cor restantes são gerados automaticamente de forma harmonizada.',
            'btn_next' => 'Avançar',

            'admin_heading' => 'Administrador 👤',
            'admin_lead'    => 'Crie seu usuário inicial (Super Admin).',
            'admin_label_name'  => 'Nome Completo',
            'admin_label_email' => 'E-mail',
            'admin_label_pass'  => 'Senha',

            'confirm_heading' => 'Confirmar 🏁',
            'confirm_lead'    => 'Revise o resumo antes de instalar.',
            'confirm_db'      => 'Banco de dados',
            'confirm_url'     => 'URL',
            'confirm_lang'    => 'Idioma',
            'confirm_admin'   => 'Administrador',
            'confirm_colors'  => 'Cores',
            'terms_text' => 'Eu aceito a <strong>Política de Uso do CMS Eolo Web</strong>, criado pela '
                . '<strong>Eolo Hosting</strong> (<a href="https://eolohosting.com" target="_blank" rel="noopener noreferrer">eolohosting.com</a>) '
                . 'e <strong>Jorge Nazario AI</strong>. O texto completo da licença está incluído '
                . 'no arquivo <code>LICENSE</code> desta instalação.',
            'btn_install' => 'Instalar Agora!',

            'done_heading' => 'Instalação Concluída! 🎉',
            'done_lead'    => 'A plataforma Eolo CMS foi configurada.',
            'done_alert'   => '<strong>Configuração concluída.</strong><br>'
                . 'O instalador foi desativado automaticamente: ele não responde mais '
                . '(retorna 404) a partir desta mesma requisição. Não é preciso apagar '
                . 'nenhuma pasta manualmente.',
            'btn_view_site'   => 'Ver Site',
            'btn_admin_panel' => 'Painel Admin',

            'error_csrf'            => 'Sua sessão expirou ou a requisição é inválida. Recarregue a página e tente novamente.',
            'error_rate_limit'      => 'Muitas tentativas de conexão seguidas. Aguarde alguns minutos e tente novamente.',
            'error_db_prefix'       => 'Erro de conexão: %s',
            'db_err_wrong_creds'    => 'Usuário ou senha incorretos.',
            'db_err_unknown_db'     => 'O banco de dados informado não existe. Verifique o nome.',
            'db_err_unreachable'    => 'Não foi possível conectar ao host. Verifique o nome/IP e se o serviço MySQL está ativo.',
            'db_err_generic'        => 'Não foi possível conectar ao banco de dados. Verifique os dados e tente novamente.',
            'error_admin_details' => 'Informe um nome, um e-mail válido e uma senha de pelo menos 10 caracteres (máximo de 72 bytes).',
            'error_terms_required'  => 'Você deve aceitar a Política de Uso do CMS para continuar com a instalação.',
            'error_session_lost'    => 'Erro crítico: os dados da sessão foram perdidos. Reinicie o processo a partir do passo 1.',
            'error_install_failed'  => 'Não foi possível concluir a instalação. Consulte o registro de erros do PHP.',
            'error_db_not_empty'    => 'O banco de dados já contém tabelas. Use um banco de dados novo e vazio.',

            'req_php_label'      => 'PHP >= 8.3',
            'req_php_desc'       => 'Versão detectada: %s',
            'req_package_signature_label' => 'Assinatura do instalador',
            'req_package_signature_desc'  => 'Verifica os arquivos. Em caso de falha, extraia o ZIP original novamente.',
            'req_pdo_label'      => 'Extensão PDO MySQL',
            'req_pdo_desc'       => 'Necessária para conectar e salvar dados no MySQL.',
            'req_mbstring_label' => 'Extensão MBString',
            'req_mbstring_desc'  => 'Manuseio correto de acentos e caracteres UTF-8.',
            'req_openssl_label'  => 'Extensão OpenSSL',
            'req_openssl_desc'   => 'Criptografia segura de senhas e tokens.',
            'req_json_label'     => 'Extensão JSON',
            'req_json_desc'      => 'Leitura/escrita das configurações e conteúdos do CMS.',
            'req_gd_label'       => 'Extensão GD',
            'req_gd_desc'        => 'Processamento e redimensionamento de imagens.',
            'req_zip_label'      => 'Extensão Zip',
            'req_zip_desc'       => 'Importação/exportação de pacotes e backups.',
            'req_core_extensions_label' => 'Extensões Fileinfo e Sodium',
            'req_core_extensions_desc'  => 'Detecção de tipos de arquivo e operações criptográficas.',
            'req_config_label'   => 'Escrita em config/ e eolo-setup/',
            'req_config_desc'    => 'Aqui são gravados a configuração e o bloqueio do instalador.',
            'req_storage_label'  => 'Pasta storage/ com permissão de escrita',
            'req_storage_desc'   => 'Caches, logs e idiomas personalizados.',
            'req_uploads_label'  => 'Pasta uploads/ com permissão de escrita',
            'req_uploads_desc'   => 'Imagens e arquivos enviados pelo painel.',
            'req_langs_label'    => 'Pasta app/Languages com permissão de escrita',
            'req_langs_desc'     => 'Traduções do CMS (es / en / pt).',
            'req_sessions_label' => 'Sessões PHP',
            'req_sessions_desc'  => 'O assistente salva o progresso entre as etapas.',
            'req_ioncube_label'  => 'ionCube Loader',
            'req_ioncube_desc'   => 'Este pacote distribui o código cifrado; sem este loader o CMS não pode ser executado.',
        ],
    ];
}
