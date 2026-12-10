<!DOCTYPE html>
<html lang="<?php echo \App\Core\LanguageService::getCurrentLang(); ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>
        <?php echo $title ?? 'Admin'; ?> - Eolo Web
    </title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Lucide Icons (auto-hospedado) -->
    <script src="<?php echo URLROOT; ?>/js/vendor/lucide.min.js?v=<?php echo filemtime(APPROOT . '/js/vendor/lucide.min.js'); ?>"></script>
    <style nonce="<?= csp_nonce() ?>">
        :root {
            --sidebar-width: 260px;
            --sidebar-collapsed-width: 80px;
            --brand-navy: #1c2234;
            --brand-orange: #d4752f;
            --brand-orange-hover: #b86226;
            --text-main: #333;
            --text-muted: #666;
            --border-color: var(--border-color);
            --bg-light: #f9fafb;
            --white: #ffffff;
            --shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        [data-theme="dark"] {
            --bg-light: #0f172a;
            --white: #1e293b;
            --text-main: #f1f5f9;
            --text-muted: #94a3b8;
            --border-color: #334155;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3);
            --brand-navy: #0b0f1a;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        body {
            background-color: var(--bg-light);
            color: var(--text-main);
            display: flex;
            min-height: 100vh;
            transition: var(--transition);
        }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background-color: var(--brand-navy);
            color: white;
            display: flex;
            flex-direction: column;
            position: fixed;
            height: 100vh;
            z-index: 100;
            transition: var(--transition);
            box-shadow: 4px 0 10px rgba(0,0,0,0.1);
        }

        body.sidebar-collapsed .sidebar {
            width: var(--sidebar-collapsed-width);
        }

        .sidebar-header {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 80px;
        }

        .sidebar-header img {
            max-width: 140px;
            height: auto;
            object-fit: contain;
            transition: var(--transition);
        }

        body.sidebar-collapsed .sidebar-header {
            justify-content: center;
            padding: 20px 0;
        }

        body.sidebar-collapsed .sidebar-header img {
            display: none;
        }

        .sidebar-nav {
            flex: 1;
            padding: 15px 0;
            overflow-y: auto;
            overflow-x: hidden;
        }

        .nav-section {
            display: flex;
            flex-direction: column;
        }

        .nav-section-title {
            padding: 14px 25px;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.4);
            letter-spacing: 1.5px;
            transition: var(--transition);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: space-between;
            user-select: none;
        }

        .nav-section-title:hover {
            color: rgba(255, 255, 255, 0.8);
        }

        .nav-section-title .chevron-icon {
            width: 16px;
            height: 16px;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            color: rgba(255, 255, 255, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .nav-section.collapsed .chevron-icon {
            transform: rotate(-90deg);
        }

        .nav-section-content {
            overflow: hidden;
            max-height: 1000px;
            transition: max-height 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .nav-section.collapsed .nav-section-content {
            max-height: 0;
        }

        /* "You are here" cue: when the section holding the active page is
           collapsed, tint its title so context isn't lost while the active
           item stays hidden. */
        .nav-section.has-active-item.collapsed .nav-section-title {
            color: var(--brand-orange);
        }
        .nav-section.has-active-item.collapsed .nav-section-title .chevron-icon {
            color: var(--brand-orange);
        }

        body.sidebar-collapsed .nav-section-title {
            padding: 15px 0;
            text-align: center;
            font-size: 10px;
            opacity: 0.5;
            justify-content: center;
        }

        body.sidebar-collapsed .nav-section-title .chevron-icon {
            display: none;
        }

        .nav-item {
            display: flex;
            align-items: center;
            padding: 12px 25px;
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            transition: var(--transition);
            gap: 15px;
            font-size: 14px;
            font-weight: 500;
            position: relative;
        }

        .nav-item i {
            flex-shrink: 0;
            width: 20px;
            height: 20px;
        }

        .nav-item span {
            white-space: nowrap;
            transition: opacity 0.2s;
        }
        .nav-badge {
            margin-left: auto; background: #ef4444; color: #fff;
            font-size: 10.5px; font-weight: 700; padding: 1px 7px;
            border-radius: 10px; min-width: 18px; text-align: center;
            line-height: 1.5;
        }
        body.sidebar-collapsed .nav-badge {
            position: absolute; top: 6px; right: 6px; margin-left: 0;
            font-size: 9px; padding: 0 5px;
        }

        body.sidebar-collapsed .nav-item {
            justify-content: center;
            padding: 15px 0;
        }

        body.sidebar-collapsed .nav-item span {
            display: none;
        }

        .nav-item:hover,
        .nav-item.active {
            background-color: rgba(255, 255, 255, 0.05);
            color: white;
        }

        .nav-item.active {
            background-color: rgba(212, 117, 47, 0.1);
            color: var(--brand-orange);
        }

        .nav-item.active::after {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 3px;
            background: var(--brand-orange);
        }

        /* Visual Densities */
        body.density-compact .nav-item { padding: 8px 25px; }
        body.density-compact .content-body { padding: 20px; }
        body.density-compact .card { padding: 15px; margin-bottom: 20px; }
        body.density-compact .form-group { margin-bottom: 12px !important; }
        body.density-compact .page-header { margin-bottom: 15px; }

        .sidebar-footer {
            padding: 15px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
        }

        .sidebar-footer .logout-form {
            width: 100%;
            margin: 0;
        }

        .sidebar-footer .logout-form > button.nav-item {
            width: 100%;
            border: 0;
            border-radius: 0;
            background: transparent;
            color: rgba(255, 255, 255, 0.7);
            text-align: left;
            appearance: none;
            -webkit-appearance: none;
            cursor: pointer;
            font: inherit;
        }

        .sidebar-footer .logout-form > button.nav-item:hover,
        .sidebar-footer .logout-form > button.nav-item:focus-visible {
            background-color: rgba(255, 255, 255, 0.05);
            color: white;
        }

        .sidebar-footer .logout-form > button.nav-item:focus-visible {
            outline: 2px solid var(--brand-orange);
            outline-offset: -2px;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            display: flex;
            flex-direction: column;
            transition: var(--transition);
            min-width: 0;
        }

        body.sidebar-collapsed .main-content {
            margin-left: var(--sidebar-collapsed-width);
        }

        .top-bar {
            height: 70px;
            background-color: var(--white);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 40px;
            position: sticky;
            top: 0;
            z-index: 90;
            transition: var(--transition);
        }

        .top-bar-left {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .sidebar-toggle {
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            transition: background 0.2s;
        }

        .sidebar-toggle:hover {
            background: rgba(255,255,255,0.05);
            color: var(--brand-orange);
        }

        .sidebar .sidebar-toggle {
            color: white;
            padding: 8px;
            border: 1px solid rgba(255,255,255,0.1);
            background: rgba(255,255,255,0.05);
            width: 38px;
            height: 38px;
        }

        .sidebar .sidebar-toggle:hover {
            background: var(--brand-orange);
            color: white;
            border-color: var(--brand-orange);
        }

        [data-theme="dark"] .sidebar-toggle:hover {
            background: rgba(255,255,255,0.1);
        }

        .theme-toggle {
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            transition: all 0.3s;
            border: 1px solid var(--border-color);
        }

        .theme-toggle:hover {
            background: var(--brand-orange);
            color: white;
            border-color: var(--brand-orange);
        }

        .user-menu {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-info {
            text-align: right;
        }

        .user-name {
            display: block;
            font-weight: 600;
            font-size: 14px;
            color: var(--text-main);
        }

        .user-role {
            font-size: 11px;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .content-body {
            padding: 40px;
            max-width: 1400px;
            width: 100%;
            margin: 0 auto;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .page-header h1, .page-header h2 {
            color: var(--text-main);
        }

        .card {
            background-color: var(--white);
            border-radius: 12px;
            padding: 25px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border-color);
            margin-bottom: 30px;
            transition: var(--transition);
        }

        /* Utils */
        .btn {
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: none;
            font-size: 14px;
        }

        .btn-primary {
            background: var(--brand-orange);
            color: white;
            box-shadow: 0 4px 10px rgba(212, 117, 47, 0.2);
        }

        .btn-primary:hover {
            background: var(--brand-orange-hover);
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(212, 117, 47, 0.3);
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--border-color);
            color: var(--text-main);
        }

        .btn-outline:hover {
            background: var(--bg-light);
            border-color: var(--brand-orange);
            color: var(--brand-orange);
        }

        .tag {
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .tag-success {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        [data-theme="dark"] select, [data-theme="dark"] input, [data-theme="dark"] textarea {
            background-color: var(--text-main);
            border-color: #334155;
            color: #f1f5f9;
        }

        /* Premium Tooltip System */
        [data-tooltip] {
            position: relative;
        }

        .tooltip-box {
            position: fixed;
            background: rgba(28, 34, 52, 0.95);
            backdrop-filter: blur(10px);
            color: white;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            pointer-events: none;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s, transform 0.2s;
            z-index: 10000;
            box-shadow: 0 8px 25px rgba(0,0,0,0.2);
            border: 1px solid rgba(255,255,255,0.15);
            max-width: 260px;
            line-height: 1.5;
            transform: translateY(10px);
        }

        .tooltip-box.visible {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        /* Guided Tour Styles */
        .tour-step-box {
            position: fixed;
            background: var(--white);
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.25);
            z-index: 10002;
            max-width: 320px;
            display: none;
            border: 1px solid var(--neutral-border);
            animation: tour-pop 0.3s cubic-bezier(0.68, -0.55, 0.27, 1.55);
        }

        @keyframes tour-pop {
            from { opacity: 0; transform: translateY(10px) scale(0.95); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .tour-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .tour-step-badge {
            background: var(--brand-orange);
            color: white;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 700;
        }

        .tour-title {
            font-weight: 700;
            color: var(--brand-navy);
            font-size: 16px;
            margin-bottom: 8px;
        }

        .tour-content {
            color: var(--brand-gray);
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .tour-footer {
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }

        .tour-btn {
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            border: none;
            text-decoration: none;
        }

        .tour-btn-next {
            background: var(--brand-orange);
            color: white;
        }

        .tour-btn-skip {
            background: var(--bg-light);
            color: var(--text-muted);
        }

        .tour-highlight {
            outline: 4px solid var(--brand-orange);
            outline-offset: 4px;
            position: relative;
            z-index: 10002 !important;
            box-shadow: 0 0 0 5000px rgba(0, 0, 0, 0.4) !important;
        }

        /* User Menu Dropdown */
        .user-menu {
            position: relative;
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 8px;
            transition: background 0.2s;
        }

        .user-menu:hover {
            background: rgba(0,0,0,0.05);
        }

        .user-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--white);
            min-width: 180px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
            margin-top: 10px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(10px);
            transition: all 0.2s;
            z-index: 1000;
            padding: 8px 0;
        }

        .user-menu.active .user-dropdown {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            color: var(--brand-navy);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: background 0.2s;
        }

        .dropdown-item:hover {
            background: var(--bg-light);
            color: var(--brand-orange);
        }

        .dropdown-divider {
            height: 1px;
            background: #edf2f7;
            margin: 8px 0;
        }
    </style>
</head>

<?php 
    $ui_prefs = isset($currentUser->ui_prefs) ? json_decode($currentUser->ui_prefs) : (object)[];
    $densityClass = ($ui_prefs->visual_density ?? 'comfortable') === 'compact' ? 'density-compact' : '';
    
    // Check for collapsed state - priority: Session override > User Default
    $isCollapsed = false;
    if (isset($ui_prefs->sidebar_remember_state) && $ui_prefs->sidebar_remember_state) {
        $isCollapsed = isset($_SESSION['sidebar_collapsed']) ? $_SESSION['sidebar_collapsed'] : ($ui_prefs->sidebar_collapsed_default ?? false);
    } else {
        $isCollapsed = $ui_prefs->sidebar_collapsed_default ?? false;
    }
?>
<body class="<?= e($densityClass) ?> <?php echo $isCollapsed ? 'sidebar-collapsed' : ''; ?>">

    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <img src="<?php echo URLROOT; ?>/imag/logo-eolo-web-white.svg" alt="Eolo Web" id="sidebarLogo">
            <button class="sidebar-toggle" id="sidebarToggle" data-tooltip="Contraer/Expandir menú">
                <i data-lucide="menu"></i>
            </button>
            <button class="sidebar-toggle" id="mobileToggle" style="display: none; color: white;">
                <i data-lucide="menu"></i>
            </button>
        </div>
        <nav class="sidebar-nav">
            <!-- INICIO -->
            <?php $isActive = ($title == 'Dashboard'); ?>
            <div class="nav-section <?php echo $isActive ? '' : 'collapsed'; ?>" data-section="home">
                <div class="nav-section-title">
                    <span><?php echo __('home'); ?></span>
                    <i data-lucide="chevron-down" class="chevron-icon"></i>
                </div>
                <div class="nav-section-content">
                    <a href="<?php echo URLROOT; ?>/admin"
                        class="nav-item <?php echo ($title == 'Dashboard') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('dashboard_tooltip'); ?>">
                        <i data-lucide="layout-dashboard"></i> <span><?php echo __('dashboard'); ?></span>
                    </a>
                </div>
            </div>

            <!-- CONTENIDO Y DISEÑO -->
            <?php
                // URL-path detection beats title-based detection: titles can
                // share substrings ("Blog" vs "Diseño de Blog") and break
                // the active-state logic. The path matches the route prefix
                // and is unambiguous.
                $reqPath = (string) ($_SERVER['REQUEST_URI'] ?? '');
                $prefix  = URLROOT;
                $startsWith = static function (string $sub) use ($reqPath, $prefix): bool {
                    return strpos($reqPath, $prefix . $sub) === 0;
                };

                $isContentDesignActive =
                       in_array($title, ['Páginas', 'Gestor de Medios', 'Gestor de Menú',
                                         'Configuración de Footer', 'Configuración WhatsApp', 'Plantillas'])
                    || $startsWith('/admin/pages')
                    || $startsWith('/admin/media')
                    || $startsWith('/admin/menu')
                    || $startsWith('/admin/branding')
                    || $startsWith('/admin/icons')
                    || $startsWith('/admin/settings/footer')
                    || $startsWith('/admin/forms')
                    || $startsWith('/admin/templates');
                $expandDefault = true;
            ?>
            <div class="nav-section <?php echo ($isContentDesignActive || $expandDefault) ? '' : 'collapsed'; ?>" data-section="content-design">
                <div class="nav-section-title">
                    <span><?php echo __('content_design'); ?></span>
                    <i data-lucide="chevron-down" class="chevron-icon"></i>
                </div>
                <div class="nav-section-content">
                    <a href="<?php echo URLROOT; ?>/admin/pages"
                        class="nav-item <?php echo $startsWith('/admin/pages') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('pages_tooltip'); ?>">
                        <i data-lucide="file-text"></i> <span><?php echo __('pages'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/media"
                        class="nav-item <?php echo $startsWith('/admin/media') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('media_tooltip'); ?>">
                        <i data-lucide="image"></i> <span><?php echo __('media'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/menu"
                        class="nav-item <?php echo $startsWith('/admin/menu') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('menus_tooltip'); ?>">
                        <i data-lucide="menu"></i> <span><?php echo __('menus'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/branding"
                        class="nav-item <?php echo $startsWith('/admin/branding') ? 'active' : ''; ?>"
                        data-tooltip="Paleta de colores y branding del sitio público">
                        <i data-lucide="palette"></i> <span>Identidad Visual</span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/icons"
                        class="nav-item <?php echo $startsWith('/admin/icons') ? 'active' : ''; ?>"
                        data-tooltip="Banco de iconos Font Awesome y Lucide">
                        <i data-lucide="shapes"></i> <span>Iconografía</span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/settings/footer"
                        class="nav-item <?php echo $startsWith('/admin/settings/footer') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('footer_tooltip'); ?>">
                        <i data-lucide="layout"></i> <span><?php echo __('footer'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/forms"
                        class="nav-item <?php echo $startsWith('/admin/forms') ? 'active' : ''; ?>"
                        data-tooltip="Constructor de formularios y bandeja de respuestas">
                        <i data-lucide="list-checks"></i> <span>Formularios</span>
                    </a>
                    <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN' || $_SESSION['user_role'] === 'CLIENT_ADMIN'): ?>
                    <a href="<?php echo URLROOT; ?>/admin/templates"
                        class="nav-item <?php echo ($title == 'Plantillas' || $startsWith('/admin/templates')) ? 'active' : ''; ?>"
                        data-tooltip="Guardar, descargar e instalar plantillas de diseño">
                        <i data-lucide="package"></i> <span>Plantillas</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- BLOG (sección dedicada — extraída de content-design para
                 agrupar Artículos + Comentarios + Diseño bajo un único
                 encabezado, patrón WordPress. El badge rojo de pendientes
                 en Comentarios funciona como llamada a la atención.) -->
            <?php
                // Match contra el prefijo /admin/blog. Subroutes específicas
                // (/comments, /design) llevan precedencia sobre la genérica
                // de Artículos.
                $isBlogSection  = $startsWith('/admin/blog');
                $isBlogComments = $startsWith('/admin/blog/comments');
                $isBlogDesign   = $startsWith('/admin/blog/design');
                $isBlogPosts    = $isBlogSection && !$isBlogComments && !$isBlogDesign;
                // No default-expand: la sección Blog solo se abre cuando uno
                // de sus items es la página activa. Mantiene el sidebar
                // limpio (solo "Contenido y diseño" arranca abierto).

                // Badge defensivo — el modelo puede no estar disponible en
                // contextos tempranos del bootstrap (fresh install).
                $pendingCommentsBadge = '';
                try {
                    $pendingCount = (new \App\Models\BlogCommentModel())->countPending();
                    if ($pendingCount > 0) {
                        $pendingCommentsBadge = '<span class="nav-badge">'
                                              . (int) $pendingCount . '</span>';
                    }
                } catch (\Throwable $e) {}
            ?>
            <div class="nav-section <?php echo $isBlogSection ? '' : 'collapsed'; ?>" data-section="blog">
                <div class="nav-section-title">
                    <span>Blog</span>
                    <i data-lucide="chevron-down" class="chevron-icon"></i>
                </div>
                <div class="nav-section-content">
                    <a href="<?php echo URLROOT; ?>/admin/blog"
                        class="nav-item <?php echo $isBlogPosts ? 'active' : ''; ?>"
                        data-tooltip="Gestionar artículos del blog">
                        <i data-lucide="edit-3"></i> <span>Artículos</span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/blog/comments"
                        class="nav-item <?php echo $isBlogComments ? 'active' : ''; ?>"
                        data-tooltip="Moderar comentarios del blog">
                        <i data-lucide="message-square"></i> <span>Comentarios</span>
                        <?php echo $pendingCommentsBadge; ?>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/blog/design"
                        class="nav-item <?php echo $isBlogDesign ? 'active' : ''; ?>"
                        data-tooltip="Configurar apariencia del blog">
                        <i data-lucide="layout-template"></i> <span>Diseño de Blog</span>
                    </a>
                </div>
            </div>

            <!-- SEO -->
            <?php $isActive = in_array($title, ['Configuración Global SEO', 'Redirecciones']); ?>
            <div class="nav-section <?php echo $isActive ? '' : 'collapsed'; ?>" data-section="seo">
                <div class="nav-section-title">
                    <span>SEO</span>
                    <i data-lucide="chevron-down" class="chevron-icon"></i>
                </div>
                <div class="nav-section-content">
                    <a href="<?php echo URLROOT; ?>/admin/settings/seo"
                        class="nav-item <?php echo ($title == 'Configuración Global SEO') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('seo_tooltip'); ?>">
                        <i data-lucide="globe"></i> <span><?php echo __('seo_global'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/redirects"
                        class="nav-item <?php echo ($title == 'Redirecciones') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('redirects_tooltip'); ?>">
                        <i data-lucide="arrow-right-left"></i> <span><?php echo __('redirects'); ?></span>
                    </a>
                </div>
            </div>

            <!-- USUARIOS -->
            <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN' || $_SESSION['user_role'] === 'CLIENT_ADMIN'): ?>
            <?php $isActive = ($title == 'Usuarios'); ?>
            <div class="nav-section <?php echo $isActive ? '' : 'collapsed'; ?>" data-section="users">
                <div class="nav-section-title">
                    <span><?php echo __('users'); ?></span>
                    <i data-lucide="chevron-down" class="chevron-icon"></i>
                </div>
                <div class="nav-section-content">
                    <a href="<?php echo URLROOT; ?>/admin/users"
                        class="nav-item <?php echo ($title == 'Usuarios') ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('users_tooltip'); ?>">
                        <i data-lucide="users"></i> <span><?php echo __('users'); ?></span>
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <!-- SISTEMA -->
            <?php $isActive = in_array($title, [__('smtp_config'), __('mail_logs'), __('maintenance'), __('audit'), __('backups'), __('security')]); ?>
            <div class="nav-section <?php echo $isActive ? '' : 'collapsed'; ?>" data-section="system">
                <div class="nav-section-title">
                    <span><?php echo __('system'); ?></span>
                    <i data-lucide="chevron-down" class="chevron-icon"></i>
                </div>
                <div class="nav-section-content">
                    <a href="<?php echo URLROOT; ?>/admin/settings/smtp"
                        class="nav-item <?php echo ($title == __('smtp_config')) ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('smtp_tooltip'); ?>">
                        <i data-lucide="mail"></i> <span><?php echo __('smtp_config'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/mail-logs"
                        class="nav-item <?php echo ($title == __('mail_logs')) ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('mail_logs_tooltip'); ?>">
                        <i data-lucide="mail-warning"></i> <span><?php echo __('mail_logs'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/settings/maintenance"
                        class="nav-item <?php echo ($title == __('maintenance')) ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('maintenance_tooltip'); ?>">
                        <i data-lucide="construction"></i> <span><?php echo __('maintenance'); ?></span>
                    </a>
                    <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN'): ?>
                    <a href="<?php echo URLROOT; ?>/admin/audit"
                        class="nav-item <?php echo ($title == __('audit')) ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('audit_tooltip'); ?>">
                        <i data-lucide="shield-check"></i> <span><?php echo __('audit'); ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_role'] === 'SUPER_ADMIN' || $_SESSION['user_role'] === 'CLIENT_ADMIN'): ?>
                    <a href="<?php echo URLROOT; ?>/admin/backups"
                        class="nav-item <?php echo ($title == __('backups')) ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('backups_tooltip'); ?>">
                        <i data-lucide="database"></i> <span><?php echo __('backups'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/security"
                        class="nav-item <?php echo ($title == __('security')) ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('security_tooltip'); ?>">
                        <i data-lucide="shield"></i> <span><?php echo __('security'); ?></span>
                    </a>
                    <a href="<?php echo URLROOT; ?>/admin/update"
                        class="nav-item <?php echo ($title == 'Actualización de Sistema') ? 'active' : ''; ?>"
                        data-tooltip="Actualizar Eolo Web">
                        <i data-lucide="arrow-up-circle"></i> <span>Actualización</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- CONFIGURACIÓN -->
            <?php $isActive = ($title == __('settings')); ?>
            <div class="nav-section <?php echo $isActive ? '' : 'collapsed'; ?>" data-section="config">
                <div class="nav-section-title">
                    <span><?php echo __('settings'); ?></span>
                    <i data-lucide="chevron-down" class="chevron-icon"></i>
                </div>
                <div class="nav-section-content">
                    <a href="<?php echo URLROOT; ?>/admin/config"
                        class="nav-item <?php echo ($title == __('settings')) ? 'active' : ''; ?>"
                        data-tooltip="<?php echo __('settings_tooltip'); ?>">
                        <i data-lucide="sliders"></i> <span><?php echo __('settings'); ?></span>
                    </a>
                </div>
            </div>
        </nav>
        <div class="sidebar-footer">
            <form action="<?php echo URLROOT; ?>/admin/logout" method="POST" class="logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="nav-item logout-button" data-tooltip="<?php echo __('logout_tooltip'); ?>">
                    <i data-lucide="log-out"></i> <span><?php echo __('logout'); ?></span>
                </button>
            </form>
        </div>
    </aside>

    <script nonce="<?= csp_nonce() ?>">
        // Reapply persisted accordion state *before* first paint to avoid a
        // flash of the server-rendered state (FOUC). Runs inline right after
        // the sidebar is parsed, not in the deferred script at the bottom.
        //
        // Precedence: an EXPLICIT user choice (saved in localStorage) always
        // wins over the server's active-state default. Forcing the active
        // section open would discard the user's manual collapse the moment
        // they navigate to one of its many pages (Contenido y Diseño groups 8
        // routes), so the saved state is authoritative. The server's
        // auto-expand only applies when there is no saved preference yet.
        //
        // To keep "you are here" context when an active section is collapsed,
        // its title is flagged with .has-active-item for a subtle accent.
        (function () {
            var saved;
            try { saved = JSON.parse(localStorage.getItem('sidebarSections') || '{}'); }
            catch (e) { saved = {}; }
            document.querySelectorAll('.sidebar .nav-section[data-section]').forEach(function (section) {
                if (section.querySelector('.nav-item.active')) {
                    section.classList.add('has-active-item');
                }
                var key = section.getAttribute('data-section');
                if (Object.prototype.hasOwnProperty.call(saved, key)) {
                    section.classList.toggle('collapsed', saved[key] === true);
                }
            });
        })();
    </script>

    <main class="main-content">
        <header class="top-bar">
            <div class="top-bar-left">
                <h2 style="font-size: 18px; font-weight: 700; color: var(--text-main);">
                    <?= e($title) ?>
                </h2>
            </div>
            <div style="display: flex; align-items: center; gap: 15px;">
                <button class="theme-toggle" id="helpTourToggle" data-tooltip="Iniciar Guía Interactiva">
                    <i data-lucide="help-circle"></i>
                </button>

                <button class="theme-toggle" id="themeToggle" data-tooltip="<?php echo __('theme_toggle_tooltip'); ?>">
                    <i data-lucide="moon"></i>
                </button>
                
                <div style="width: 1px; height: 30px; background: var(--border-color); margin: 0 5px;"></div>

                <div class="user-menu" id="userMenu">
                    <div class="user-info">
                        <span class="user-name">
                            <?= e($_SESSION['user_name'] ?? '') ?>
                        </span>
                        <span class="user-role">
                            <?= e($_SESSION['user_role'] ?? '') ?>
                        </span>
                    </div>
                    <div style="width: 40px; height: 40px; background: var(--brand-navy); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-weight: 700; color: white; border: 2px solid var(--border-color);">
                        <?= e(strtoupper(substr($_SESSION['user_name'] ?? '?', 0, 1))) ?>
                    </div>

                    <div class="user-dropdown">
                        <a href="<?php echo URLROOT; ?>/admin/users_profile" class="dropdown-item">
                            <i data-lucide="user" class="u-icon-16"></i> <?php echo __('my_profile'); ?>
                        </a>
                        <div class="dropdown-divider"></div>
                        <form action="<?php echo URLROOT; ?>/admin/logout" method="POST">
                            <?= csrf_field() ?>
                            <button type="submit" class="dropdown-item" style="color: #ef4444; border: 0; background: none; width: 100%; text-align: left;">
                                <i data-lucide="log-out" class="u-icon-16"></i> <?php echo __('logout'); ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <section class="content-body">

    <script nonce="<?= csp_nonce() ?>">
        // --- Persistence for Sidebar and Theme ---
        const body = document.body;
        const html = document.documentElement;
        const sidebarToggle = document.getElementById('sidebarToggle');
        const themeToggle = document.getElementById('themeToggle');

        // Initial State Sidebar
        const storedSidebar = localStorage.getItem('sidebarCollapsed');
        if (storedSidebar === 'true') {
            body.classList.add('sidebar-collapsed');
        } else if (storedSidebar === 'false') {
            body.classList.remove('sidebar-collapsed');
        }

        sidebarToggle.addEventListener('click', () => {
            body.classList.toggle('sidebar-collapsed');
            localStorage.setItem('sidebarCollapsed', body.classList.contains('sidebar-collapsed'));
            // Refresh icons in case size changed or labels hidden
            if (window.lucide) lucide.createIcons();
        });

        // Initial State Theme
        const currentTheme = localStorage.getItem('theme') || 'light';
        html.setAttribute('data-theme', currentTheme);
        updateThemeIcon(currentTheme);

        themeToggle.addEventListener('click', () => {
            const newTheme = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            updateThemeIcon(newTheme);
        });

        function updateThemeIcon(theme) {
            const iconName = theme === 'dark' ? 'sun' : 'moon';
            const icon = themeToggle.querySelector('i, svg');
            if (icon) icon.setAttribute('data-lucide', iconName);
            if (window.lucide) lucide.createIcons();
        }

        // Premium Tooltip System
        const tooltip = document.createElement('div');
        tooltip.className = 'tooltip-box';
        document.body.appendChild(tooltip);

        document.addEventListener('mouseover', (e) => {
            if (!e.target || e.target.nodeType !== 1) return;
            const target = e.target.closest('[data-tooltip]');
            if (!target) return;

            const text = target.getAttribute('data-tooltip');
            tooltip.textContent = text;
            
            const rect = target.getBoundingClientRect();
            tooltip.classList.add('visible');
            
            const actualTooltipRect = tooltip.getBoundingClientRect();

            let top = rect.top + (rect.height / 2) - (actualTooltipRect.height / 2);
            let left = rect.right + 15;

            // Adjustments for collapsed sidebar or screen edges
            if (top < 10) top = 10;
            if (left + actualTooltipRect.width > window.innerWidth - 20) {
                left = rect.left - actualTooltipRect.width - 15;
            }
            if (top + actualTooltipRect.height > window.innerHeight - 10) {
                top = window.innerHeight - actualTooltipRect.height - 10;
            }

            tooltip.style.top = `${top}px`;
            tooltip.style.left = `${left}px`;
        });

        document.addEventListener('mouseout', (e) => {
            if (!e.target || e.target.nodeType !== 1) return;
            const target = e.target.closest('[data-tooltip]');
            if (target) {
                if (e.relatedTarget && target.contains(e.relatedTarget)) return;
                tooltip.classList.remove('visible');
            }
        });

        // Sidebar Accordion Logic — toggle + persist per-section state so the
        // user's expand/collapse choices survive navigation and reloads. The
        // on-load reapply (inline script right after the sidebar) reads this
        // same `sidebarSections` object.
        const readSidebarSections = () => {
            try { return JSON.parse(localStorage.getItem('sidebarSections') || '{}'); }
            catch (e) { return {}; }
        };
        document.querySelectorAll('.nav-section').forEach(section => {
            const title = section.querySelector('.nav-section-title');
            if (title) {
                title.addEventListener('click', () => {
                    section.classList.toggle('collapsed');
                    const key = section.getAttribute('data-section');
                    if (key) {
                        const state = readSidebarSections();
                        state[key] = section.classList.contains('collapsed');
                        localStorage.setItem('sidebarSections', JSON.stringify(state));
                    }
                });
            }
        });

        // User Menu Dropdown Toggle
        const userMenu = document.getElementById('userMenu');
        if (userMenu) {
            userMenu.onclick = (e) => {
                e.stopPropagation();
                userMenu.classList.toggle('active');
            };
            
            document.addEventListener('click', () => {
                userMenu.classList.remove('active');
            });
        }

        if (window.lucide) {
            lucide.createIcons();
        }

        // --- Interactive Help Tour ---
        const tourSteps = [
            {
                element: '.top-bar',
                title: 'Cabecera Superior',
                content: 'Aquí encontrarás el título de la página actual y las opciones rápidas como el cambio de tema oscuro/claro y tu perfil.',
                position: 'bottom'
            },
            {
                element: '.sidebar',
                title: 'Menú Lateral',
                content: 'Este es el menú de navegación principal. Desde aquí puedes acceder a todas las secciones y configuraciones del sistema.',
                position: 'right'
            },
            {
                element: '.content-body',
                title: 'Área de Trabajo Central',
                content: 'Aquí se mostrarán los datos y formularios correspondientes a la opción del menú que hayas seleccionado.',
                position: 'center'
            },
            {
                element: '#userMenu',
                title: 'Tu Perfil',
                content: 'Accede a tus datos personales o cierra tu sesión desde aquí.',
                position: 'bottom'
            }
        ];

        let currentTourStep = 0;
        let tourBox = null;

        function createTourBox() {
            if (tourBox) return;
            tourBox = document.createElement('div');
            tourBox.className = 'tour-step-box';
            document.body.appendChild(tourBox);
        }

        function showTourStep(index) {
            if (index >= tourSteps.length) {
                endTour();
                return;
            }

            const step = tourSteps[index];
            const target = document.querySelector(step.element);

            if (!target) {
                showTourStep(index + 1);
                return;
            }

            // Remove previous highlights
            document.querySelectorAll('.tour-highlight').forEach(el => el.classList.remove('tour-highlight'));
            
            // Add highlight to current target
            target.classList.add('tour-highlight');
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });

            tourBox.innerHTML = `
                <div class="tour-header">
                    <span class="tour-step-badge">Paso ${index + 1} de ${tourSteps.length}</span>
                </div>
                <div class="tour-title">${step.title}</div>
                <div class="tour-content">${step.content}</div>
                <div class="tour-footer">
                    <button class="tour-btn tour-btn-skip" onclick="endTour()">Omitir</button>
                    <button class="tour-btn tour-btn-next" onclick="nextTourStep()">
                        ${index === tourSteps.length - 1 ? 'Finalizar' : 'Siguiente'}
                    </button>
                </div>
            `;

            tourBox.style.display = 'block';

            // Positioning
            setTimeout(() => {
                const rect = target.getBoundingClientRect();
                const boxRect = tourBox.getBoundingClientRect();
                let top = 0, left = 0;

                switch(step.position) {
                    case 'bottom':
                        top = rect.bottom + 15;
                        left = rect.left + (rect.width / 2) - (boxRect.width / 2);
                        break;
                    case 'right':
                        top = rect.top + (rect.height / 2) - (boxRect.height / 2);
                        left = rect.right + 15;
                        break;
                    case 'center':
                        top = window.innerHeight / 2 - boxRect.height / 2;
                        left = window.innerWidth / 2 - boxRect.width / 2;
                        break;
                }

                // Adjust to screen bounds
                if (top < 10) top = 10;
                if (left < 10) left = 10;
                if (left + boxRect.width > window.innerWidth - 10) left = window.innerWidth - boxRect.width - 10;
                if (top + boxRect.height > window.innerHeight - 10) top = window.innerHeight - boxRect.height - 10;

                tourBox.style.top = `${top}px`;
                tourBox.style.left = `${left}px`;
            }, 50);
        }

        window.nextTourStep = function() {
            currentTourStep++;
            showTourStep(currentTourStep);
        };

        window.endTour = function() {
            if (tourBox) tourBox.style.display = 'none';
            document.querySelectorAll('.tour-highlight').forEach(el => el.classList.remove('tour-highlight'));
            currentTourStep = 0;
        };

        const helpTourToggle = document.getElementById('helpTourToggle');
        if (helpTourToggle) {
            helpTourToggle.addEventListener('click', () => {
                createTourBox();
                currentTourStep = 0;
                showTourStep(currentTourStep);
            });
        }

        // Helper: submit a destructive action via POST + CSRF.
        // Use from buttons that can't live inside an enclosing <form>.
        window.postWithCsrf = function(url, confirmMsg) {
            if (confirmMsg && !window.confirm(confirmMsg)) return false;
            const meta = document.querySelector('meta[name="csrf-token"]');
            const token = meta ? meta.content : '';
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            form.style.display = 'none';
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'csrf_token';
            input.value = token;
            form.appendChild(input);
            document.body.appendChild(form);
            form.submit();
            return true;
        };
    </script>
