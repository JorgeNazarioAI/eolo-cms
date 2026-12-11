<?php
/**
 * Builds the incremental update package for CMS_VERSION 2.0.1, in the exact
 * format app/Controllers/Admin/UpdateController.php + app/Services/UpdateService.php
 * expect (see their whitelist: UpdateService::dirPrefixes()/fileTargets()/metaFiles()).
 *
 * Unlike scripts/package.php (a full fresh-install package), this ships ONLY
 * the files selected for this incremental update: it must not
 * include unrelated in-progress files that happen to be uncommitted in the
 * working tree.
 *
 * Output: dist/eolo-cms-update-2.0.1.zip
 * Usage:  php scripts/package-update-2.0.1.php
 */

$root = dirname(__DIR__);
$distDir = $root . '/dist';
if (!is_dir($distDir)) {
    mkdir($distDir, 0755, true);
}
$zipPath = $distDir . '/eolo-cms-update-2.0.1.zip';
if (is_file($zipPath)) {
    unlink($zipPath);
}

// Exact relative paths changed by this update. Every one of these must sit
// under an UpdateService-allowed prefix/file (app/, apps/, css/, js/, imag/,
// index.php, .htaccess) or the whole upload gets rejected pre-extraction.
$files = [
    // Core (CLASS_CORE — always overwritten on the target)
    'index.php',
    'app/Core/Session.php',
    'app/Core/Security.php',
    'app/Core/helpers.php',
    'app/Core/CommentSpamFilter.php',
    'app/Core/SectionPresenter.php',
    'app/Controllers/Admin/BaseAdminController.php',
    'app/Controllers/Admin/AuthController.php',
    'app/Controllers/Admin/UpdateController.php',
    'app/Views/admin/system/update.twig',
    'app/Views/admin/system/update.view.php',
    'eolo-setup/index.php',
    'app/Services/AuthenticationService.php',
    'app/Services/AuthEventService.php',
    'app/Services/LoginSecurityPolicyService.php',
    'app/Services/PasswordResetService.php',
    'app/Services/UserSessionsService.php',

    // Builder and template exchange. The same SQL runs in the wizard and updater.
    'app/Core/SectionSchema.php',
    'app/Core/CacheService.php',
    'app/Core/TwigService.php',
    'app/Controllers/HomeController.php',
    'app/Core/SectionMedia.php',
    'app/Core/PageBuilderPresenter.php',
    'app/Controllers/Admin/PagesController.php',
    'app/Controllers/Admin/TemplatesController.php',
    'app/Controllers/PageController.php',
    'app/Models/PageModel.php',
    'app/Models/FormModel.php',
    'app/Models/RedirectModel.php',
    'app/Services/PageRevisionService.php',
    'app/Services/TemplateExporter.php',
    'app/Services/TemplateInstaller.php',
    'app/Services/TemplateValidator.php',
    'app/Views/admin/pages/edit.twig',
    'app/Views/admin/pages/sections/_card.twig',
    'app/Views/admin/pages/sections/_form_wrapper.twig',
    'app/Views/admin/pages/sections/_wireframes.twig',
    'app/Views/admin/pages/sections/cinematic_hero_form.twig',
    'app/Views/admin/pages/sections/hero_animated_form.twig',
    'app/Views/admin/pages/sections/product_gallery_form.twig',
    'app/Views/admin/pages/sections/accordion_form.twig',
    'app/Views/sections/hero.twig',
    'app/Views/sections/cinematic_hero.twig',
    'app/Views/sections/hero_animated.twig',
    'app/Views/sections/product_gallery.twig',
    'app/Views/sections/accordion.twig',
    'app/Views/pages/dynamic.twig',
    'eolo-setup/installer.sql',
    'eolo-setup/builder-schema.sql',

    // Admin authentication/layout — includes the password-only login and the
    // normalized POST logout button (no browser-default white rectangle).
    'app/Views/admin/auth/login.twig',
    'app/Views/admin/layout/base.twig',
    'app/Views/admin/layout/header.view.php',
    'css/admin.css',

    // eolo-speed App (CLASS_CORE — apps/ isn't in the CLASS_USER list)
    'apps/eolo-speed/app.json',
    'apps/eolo-speed/src/EoloSpeedApp.php',
    'apps/eolo-speed/src/PageCache.php',
    'apps/eolo-speed/src/HtmlMinifier.php',
    'apps/eolo-speed/src/Controllers/PurgeController.php',
    'apps/eolo-speed/views/settings.twig',

    // Root .htaccess (CLASS_HTACCESS — kept as .htaccess.dist if customized)
    '.htaccess',

    // Public assets (CLASS_USER — SHA-256 checked against the target's own
    // baseline; only overwritten if unmodified there, otherwise saved as
    // <file>.new-system for manual review)
    'css/style.css',
    'css/vendor/fonts/inter-variable-latin.woff2',
    'imag/placeholders/default-media.svg',

    // Non-admin Twig views (CLASS_USER — same pristine-check as above)
    'app/Views/layout/base.twig',
    'app/Views/maintenance.twig',
    'app/Views/home/index.twig',
    'app/Views/pages/category.twig',
    'app/Views/blog/index.twig',
    'app/Views/blog/_card.twig',
    'app/Views/blog/single.twig',
    'app/Views/sections/two_column.twig',
    'app/Views/sections/cards_grid.twig',
    'app/Views/sections/banner_cta.twig',
    'app/Views/sections/contact_form.twig',
];

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "No se pudo crear el ZIP.\n");
    exit(1);
}

$missing = [];
foreach ($files as $rel) {
    $abs = $root . '/' . $rel;
    if (!is_file($abs)) {
        $missing[] = $rel;
        continue;
    }
    $zip->addFile($abs, $rel);
}

if (!$zip->addFile($root . '/eolo-setup/builder-schema.sql', 'update.sql')) {
    throw new RuntimeException('No se pudo incluir la migración del constructor.');
}

$manifest = [
    'min_version'      => '2.0.0',
    'target_version'   => '2.0.1',
    'config_constants' => new stdClass(), // none needed by this update
    'obsolete'         => [],
];
$zip->addFromString(
    'update_manifest.json',
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
);

$zip->close();

if ($missing) {
    fwrite(STDERR, "Aviso: no se encontraron " . count($missing) . " archivo(s):\n");
    foreach ($missing as $m) {
        fwrite(STDERR, "  - $m\n");
    }
}

$sha256 = hash_file('sha256', $zipPath);
$size   = filesize($zipPath);

echo "Paquete generado: $zipPath\n";
echo "Tamaño: " . number_format($size) . " bytes\n";
echo "SHA-256: $sha256\n";
echo "Firma el ZIP definitivo con bin/update-sign.php sign antes de distribuirlo.\n";
