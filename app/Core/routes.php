<?php
declare(strict_types=1);

/** @var \App\Core\Router $router */
// Routes
$router->add('', 'HomeController@index');
$router->add('inicio', 'HomeController@index');
$router->add('health', 'HomeController@health');
$router->add('contact/submit', 'ContactController@submit');

// SEO — public XML sitemap & dynamic robots.txt
$router->add('sitemap.xml', 'SitemapController@index');
$router->add('robots.txt',  'RobotsController@index');

// Page category listing (Frontend) — must precede the PageController@show
// catch-all so it isn't treated as a page slug.
$router->add('paginas/categoria/:slug',     'PageController@byCategory');
$router->add('admin/pages/preview/:id',     'Admin/PagesController@preview');

// Blog Routes (Frontend)
$router->add('blog',                        'BlogFrontendController@index');
$router->add('blog/buscar',                 'BlogFrontendController@search');
$router->add('blog/categoria/:slug',        'BlogFrontendController@byCategory');
$router->add('blog/etiqueta/:slug',         'BlogFrontendController@byTag');
$router->add('blog/:slug/comment',          'BlogFrontendController@saveComment');
$router->add('blog/:slug',                  'BlogFrontendController@single');

// Admin Routes
$router->add('admin/settings/smtp', 'Admin/SettingsController@smtp');
$router->add('admin/settings/update-smtp', 'Admin/SettingsController@updateSmtp');
$router->add('admin/seo/analyze', 'Admin/SeoController@analyzeAjax');
$router->add('admin/seo/validate-schema', 'Admin/SeoController@validateSchema', ['methods' => ['POST']]);
$router->add('admin/seo/suggest-blog-meta', 'Admin/SeoController@suggestBlogMeta', ['methods' => ['POST']]);
$router->add('admin/seo/post-insights', 'Admin/SeoController@postInsights', ['methods' => ['POST']]);
$router->add('admin/seo/suggest-meta', 'Admin/SeoController@suggestMeta');
$router->add('admin/seo', 'Admin/SeoController@index');
$router->add('admin/seo/local', 'Admin/SettingsController@seoLocal');
$router->add('admin/seo/local/update', 'Admin/SettingsController@updateSeoLocal');
$router->add('admin/seo/404', 'Admin/RedirectsController@notFound');
$router->add('admin/seo/404/redirect/:id', 'Admin/RedirectsController@redirectFrom404');
$router->add('admin/seo/404/dismiss/:id', 'Admin/RedirectsController@dismiss404');
$router->add('admin/seo/keywords', 'Admin/SeoKeywordsController@index');
$router->add('admin/seo/keywords/save', 'Admin/SeoKeywordsController@save');
$router->add('admin/seo/keywords/delete/:id', 'Admin/SeoKeywordsController@delete');
$router->add('admin/settings/seo', 'Admin/SettingsController@seo');
$router->add('admin/settings/update-seo', 'Admin/SettingsController@updateSeo');
$router->add('admin', 'Admin/AdminController@index');
$router->add('admin/login', 'Admin/AuthController@login');
$router->add('admin/forgot-password', 'Admin/AuthController@forgotPassword');
$router->add('admin/reset-password', 'Admin/AuthController@resetPassword');

// Real-time slug collision check (pages/posts/forms editors)
$router->add('admin/ajax/verify-slug', 'Admin/SlugController@verify');
$router->add('admin/logout', 'Admin/AuthController@logout');

// Pages
$router->add('admin/pages', 'Admin/PagesController@index');
$router->add('admin/pages/create', 'Admin/PagesController@create');
$router->add('admin/pages/edit/:id', 'Admin/PagesController@edit');
$router->add('admin/pages/autosave/:id', 'Admin/PagesController@autosave');
$router->add('admin/pages/revisions/:id', 'Admin/PagesController@revisions');
$router->add('admin/pages/revisions/restore/:id', 'Admin/PagesController@restoreRevision');
$router->add('admin/pages/delete/:id', 'Admin/PagesController@delete');
$router->add('admin/pages/trash', 'Admin/PagesController@trash');
$router->add('admin/pages/restore/:id', 'Admin/PagesController@restore');
$router->add('admin/pages/permanent-delete/:id', 'Admin/PagesController@deletePermanent');
$router->add('admin/pages/duplicate/:id', 'Admin/PagesController@duplicate');
$router->add('admin/pages/bulk',           'Admin/PagesController@bulk');
$router->add('admin/pages/reorder',        'Admin/PagesController@reorderPages');

// Page categories (taxonomy CRUD — independent from blog categories).
$router->add('admin/pages/categories', 'Admin/PagesController@categories');
$router->add('admin/pages/categories/save', 'Admin/PagesController@saveCategory');
$router->add('admin/pages/categories/delete/:id', 'Admin/PagesController@deleteCategory');

// Sections
$router->add('admin/pages/sections/add/:id', 'Admin/PagesController@addSection');
$router->add('admin/pages/sections/form/:id', 'Admin/PagesController@sectionForm');
$router->add('admin/pages/sections/update/:id', 'Admin/PagesController@updateSection');
$router->add('admin/pages/sections/delete/:id', 'Admin/PagesController@deleteSection');
$router->add('admin/pages/sections/restore/:id', 'Admin/PagesController@restoreSection');
$router->add('admin/pages/sections/permanent-delete/:id', 'Admin/PagesController@deletePermanentSection');
$router->add('admin/pages/sections/toggle/:id', 'Admin/PagesController@toggleSection');
$router->add('admin/pages/sections/reorder/:id', 'Admin/PagesController@reorderSections');
$router->add('admin/pages/sections/duplicate/:id', 'Admin/PagesController@duplicateSection');
$router->add('admin/pages/sections/move/:id', 'Admin/PagesController@moveSection', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/add/:id', 'Admin/PagesController@addCompositionRow', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/row/update/:id', 'Admin/PagesController@updateCompositionRow', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/undo/:id', 'Admin/PagesController@compositionUndo', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/redo/:id', 'Admin/PagesController@compositionRedo', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/templates/save/:id', 'Admin/PagesController@saveCompositionTemplate', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/templates/insert/:id', 'Admin/PagesController@insertCompositionTemplate', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/templates/archive/:id', 'Admin/PagesController@archiveCompositionTemplate', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/composition/templates/restore-version/:id', 'Admin/PagesController@restoreCompositionTemplateVersion', ['methods' => ['POST'], 'role' => 'EDITOR']);
$router->add('admin/pages/sections/save-global/:id', 'Admin/PagesController@saveSectionAsGlobal');
$router->add('admin/pages/sections/add-global/:id', 'Admin/PagesController@addGlobalSection');
$router->add('admin/pages/sections/copy/:id', 'Admin/PagesController@copySectionData');
$router->add('admin/pages/sections/paste/:id', 'Admin/PagesController@pasteSection');
$router->add('admin/pages/components/impact/:id', 'Admin/PagesController@globalComponentImpact');
$router->add('admin/pages/components/rename/:id', 'Admin/PagesController@renameGlobalComponent');
$router->add('admin/pages/components/duplicate/:id', 'Admin/PagesController@duplicateGlobalComponent');
$router->add('admin/pages/components/archive/:id', 'Admin/PagesController@archiveGlobalComponent');
$router->add('admin/pages/sections/global/delete/:id', 'Admin/PagesController@deleteGlobalBlock');

// Page Publishing Actions
$router->add('admin/pages/publication-review/:id', 'Admin/PagesController@publicationReview');
$router->add('admin/pages/publish/:id', 'Admin/PagesController@publishNow');
$router->add('admin/pages/draft/:id', 'Admin/PagesController@setToDraft');
$router->add('admin/tools/run-scheduler', 'Admin/PagesController@runScheduler');

// Redirects
$router->add('admin/redirects', 'Admin/RedirectsController@index');
$router->add('admin/redirects/create', 'Admin/RedirectsController@create');
$router->add('admin/redirects/edit/:id', 'Admin/RedirectsController@edit', ['methods' => ['GET', 'HEAD', 'POST'], 'role' => 'EDITOR']);
$router->add('admin/redirects/toggle/:id', 'Admin/RedirectsController@toggle');
$router->add('admin/redirects/delete/:id', 'Admin/RedirectsController@delete');

// Mail Logs
$router->add('admin/mail-logs', 'Admin/MailLogsController@index');
$router->add('admin/mail-logs/test', 'Admin/MailLogsController@testEmail');

// Blog
$router->add('admin/blog', 'Admin\BlogController@index');
$router->add('admin/blog/create', 'Admin\BlogController@create');
$router->add('admin/blog/edit/:id', 'Admin\BlogController@edit');
$router->add('admin/blog/save', 'Admin\BlogController@save', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/blog/autosave/:id', 'Admin\BlogController@autosave', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/blog/delete/:id', 'Admin\BlogController@delete');
$router->add('admin/blog/duplicate/:id', 'Admin\BlogController@duplicate');
$router->add('admin/blog/restore/:id',   'Admin\BlogController@restore');
$router->add('admin/blog/permanent-delete/:id', 'Admin\BlogController@deletePermanent');
$router->add('admin/blog/bulk', 'Admin\BlogController@bulk');

// Comentarios del blog
$router->add('admin/blog/comments',                'Admin\BlogController@comments');
$router->add('admin/blog/comments/approve/:id',    'Admin\BlogController@approveComment');
$router->add('admin/blog/comments/spam/:id',       'Admin\BlogController@spamComment');
$router->add('admin/blog/comments/unspam/:id',     'Admin\BlogController@unspamComment');
$router->add('admin/blog/comments/delete/:id',     'Admin\BlogController@deleteComment');
$router->add('admin/blog/comments/bulk',           'Admin\BlogController@bulkComments');
$router->add('admin/blog/categories', 'Admin\BlogController@categories');
$router->add('admin/blog/categories/save', 'Admin\BlogController@saveCategory');
$router->add('admin/blog/categories/delete/:id', 'Admin\BlogController@deleteCategory');
$router->add('admin/blog/tags/suggest', 'Admin\BlogController@tagsSuggest');
$router->add('admin/blog/design', 'Admin\BlogController@design');
$router->add('admin/blog/design/save', 'Admin\BlogController@saveDesign');

// Media
$router->add('admin/media', 'Admin/MediaController@index');
$router->add('admin/media/upload', 'Admin/MediaController@upload');
$router->add('admin/media/createFolder', 'Admin/MediaController@createFolder');
$router->add('admin/media/deleteFolder/:id', 'Admin/MediaController@deleteFolder');
$router->add('admin/media/move', 'Admin/MediaController@move');
$router->add('admin/media/delete/:id', 'Admin/MediaController@delete');
$router->add('admin/media/bulk-delete', 'Admin/MediaController@bulkDelete');
$router->add('admin/media/trash', 'Admin/MediaController@trash');
$router->add('admin/media/restore/:id', 'Admin/MediaController@restore');
$router->add('admin/media/bulk-restore', 'Admin/MediaController@bulkRestore');
$router->add('admin/media/delete-permanent/:id', 'Admin/MediaController@deletePermanent');
$router->add('admin/media/bulk-delete-permanent', 'Admin/MediaController@bulkDeletePermanent');
$router->add('admin/media/empty-trash', 'Admin/MediaController@emptyTrash');
$router->add('admin/media/browse', 'Admin/MediaController@browse');
$router->add('admin/media/ajax', 'Admin/MediaController@getAjax');

// Users
$router->add('admin/users_profile', 'Admin/UsersController@profile');
$router->add('admin/users_update_profile', 'Admin/UsersController@updateProfile');
$router->add('admin/users', 'Admin/UsersController@index');
$router->add('admin/users/create', 'Admin/UsersController@create');
$router->add('admin/users/edit/:id', 'Admin/UsersController@edit');
$router->add('admin/users/update/:id', 'Admin/UsersController@update');
$router->add('admin/users/delete/:id', 'Admin/UsersController@delete');

// Menu Builder
$router->add('admin/menu', 'Admin/MenuController@index');
$router->add('admin/menu/create', 'Admin/MenuController@create');
$router->add('admin/menu/update/:id', 'Admin/MenuController@update');
$router->add('admin/menu/delete/:id', 'Admin/MenuController@delete');
$router->add('admin/menu/trash', 'Admin/MenuController@trash');
$router->add('admin/menu/restore/:id', 'Admin/MenuController@restore');
$router->add('admin/menu/deletePermanent/:id', 'Admin/MenuController@deletePermanent');
$router->add('admin/menu/reorder', 'Admin/MenuController@reorder');
$router->add('admin/menu/settings', 'Admin/MenuController@settings');
$router->add('admin/menu/fix-db', 'Admin/MenuController@fixDb');

// Branding (corporate colors)
$router->add('admin/branding',         'Admin/BrandingController@index');
$router->add('admin/branding/update',  'Admin/BrandingController@update');
$router->add('admin/branding/color-library', 'Admin/BrandingController@updateColorLibrary');
$router->add('admin/branding/publish', 'Admin/BrandingController@publishDesignDraft');
$router->add('admin/branding/discard', 'Admin/BrandingController@discardDesignDraft');
$router->add('admin/branding/restore/:id', 'Admin/BrandingController@restoreDesignRevision');
$router->add('admin/branding/reset',   'Admin/BrandingController@reset');

// Iconografía (icon bank + catalog endpoint)
$router->add('admin/icons',         'Admin/IconController@index');
$router->add('admin/icons/catalog', 'Admin/IconController@catalog');

// Iconos custom de la marca
$router->add('admin/icons/custom',                  'Admin/CustomIconController@index');
$router->add('admin/icons/custom/list',             'Admin/CustomIconController@list');
$router->add('admin/icons/custom/upload',           'Admin/CustomIconController@upload');
$router->add('admin/icons/custom/update/:id',       'Admin/CustomIconController@update');
$router->add('admin/icons/custom/delete/:id',       'Admin/CustomIconController@delete');
$router->add('admin/icons/custom/refs/:id',         'Admin/CustomIconController@refs');
$router->add('admin/icons/custom/replace/:id',      'Admin/CustomIconController@replaceAndDelete');

// Audit
$router->add('admin/audit', 'Admin/AuditController@index', ['methods' => ['GET', 'HEAD'], 'role' => 'SUPER_ADMIN']);
$router->add('admin/audit/reset', 'Admin/AuditController@reset');
$router->add('admin/audit/settings', 'Admin/AuditController@updateSettings', ['methods' => ['POST'], 'role' => 'SUPER_ADMIN']);

// Settings
$router->add('admin/settings/footer', 'Admin/SettingsController@footer');
$router->add('admin/settings/footer/update', 'Admin/SettingsController@updateFooter');
$router->add('admin/settings/maintenance', 'Admin/SettingsController@maintenance');
$router->add('admin/settings/maintenance/update', 'Admin/SettingsController@updateMaintenance');

// NEW: Backup & Security
$router->add('admin/backups', 'Admin/BackupController@index');
$router->add('admin/backups/create', 'Admin/BackupController@create');
$router->add('admin/backups/download/:filename', 'Admin/BackupController@download');
$router->add('admin/backups/restore/:filename', 'Admin/BackupController@restore');
$router->add('admin/backups/verify/:filename', 'Admin/BackupController@verify');
$router->add('admin/backups/delete/:filename', 'Admin/BackupController@delete');

// Security Dashboard
$router->add('admin/security/run-scan',            'Admin/SecurityController@runScan', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/security/report',              'Admin/SecurityController@report', ['methods' => ['GET', 'HEAD'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/security/set-baseline',        'Admin/SecurityController@setBaseline', ['methods' => ['POST'], 'role' => 'SUPER_ADMIN']);
$router->add('admin/security/download/json',       'Admin/SecurityController@downloadJson', ['methods' => ['GET', 'HEAD'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/security/download/md',         'Admin/SecurityController@downloadMarkdown', ['methods' => ['GET', 'HEAD'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/security/sessions/kill/:id',   'Admin/SecurityController@killSession', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/security/sessions/kill-mine',  'Admin/SecurityController@killOtherSessions', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/security/policy',              'Admin/SecurityController@updatePolicy', ['methods' => ['POST'], 'role' => 'SUPER_ADMIN']);
$router->add('admin/security/filesystem',          'Admin/SecurityController@checkFilesystem', ['methods' => ['POST'], 'role' => 'CLIENT_ADMIN']);
$router->add('admin/security',                     'Admin/SecurityController@index');

// CSP violation reporter — public endpoint (browsers POST here).
$router->add('csp-report', 'CspReportController@ingest');

// Update System
$router->add('admin/update', 'Admin/UpdateController@index');
$router->add('admin/update/upload', 'Admin/UpdateController@upload');
$router->add('admin/update/catalogue', 'Admin/UpdateController@catalogue', ['methods' => ['POST'], 'role' => 'SUPER_ADMIN']);

// Configuration Section
$router->add('admin/config', 'Admin/ConfigController@index');
$router->add('admin/config/update-general', 'Admin/ConfigController@updateGeneral');
$router->add('admin/config/update-language', 'Admin/ConfigController@updateLanguage');
$router->add('admin/config/update-ui', 'Admin/ConfigController@updateUI');
$router->add('admin/config/translations/export', 'Admin/ConfigController@exportTranslations');
$router->add('admin/config/translations/import', 'Admin/ConfigController@importTranslations');
$router->add('admin/config/translations/download-template', 'Admin/ConfigController@downloadTemplate');
$router->add('admin/config/translations/restore', 'Admin/ConfigController@restoreTranslations');

$router->add('admin/about', 'Admin/AboutController@index');
$router->add('admin/license', 'Admin/LicenseController@index');
$router->add('admin/license/activate', 'Admin/LicenseController@activate');

// Maintenance & Fixes
$router->add('admin/fix', 'Admin/FixController@index');
$router->add('admin/fix/media', 'Admin/FixController@media');
$router->add('admin/fix/uploads', 'Admin/FixController@uploads');

// Templates (Plantillas) — package/share full site designs as .zip
$router->add('admin/templates',                                'Admin/TemplatesController@index');
$router->add('admin/templates/save-current',                   'Admin/TemplatesController@saveCurrent');
$router->add('admin/templates/upload',                         'Admin/TemplatesController@upload');
$router->add('admin/templates/preview/:slug',                  'Admin/TemplatesController@preview');
$router->add('admin/templates/install/:slug',                  'Admin/TemplatesController@install');
$router->add('admin/templates/delete/:slug',                   'Admin/TemplatesController@delete');
$router->add('admin/templates/download/:slug',                 'Admin/TemplatesController@download');
$router->add('admin/templates/screenshot/:slug',               'Admin/TemplatesController@screenshot');
$router->add('admin/templates/restore-pre-install/:backup_id', 'Admin/TemplatesController@restorePreInstall');
$router->add('admin/templates/example-zip',                    'Admin/TemplatesController@downloadExample');

// Dynamic Form Builder
$router->add('admin/forms',                                    'Admin/FormsController@index');
$router->add('admin/forms/create',                             'Admin/FormsController@create');
$router->add('admin/forms/save',                               'Admin/FormsController@save');
$router->add('admin/forms/edit/:id',                           'Admin/FormsController@edit');
$router->add('admin/forms/fields/:id',                         'Admin/FormsController@saveFields');
$router->add('admin/forms/delete/:id',                         'Admin/FormsController@delete');
$router->add('admin/forms/submissions/:id',                    'Admin/FormsController@submissions');
$router->add('admin/forms/submissions/:id/status/:sub',        'Admin/FormsController@submissionStatus');
$router->add('admin/forms/submissions/:id/delete/:sub',        'Admin/FormsController@submissionDelete');
$router->add('admin/forms/submissions/:id/retry/:sub',          'Admin/FormsController@retrySubmission');
$router->add('admin/forms/export/:id',                         'Admin/FormsController@export');
$router->add('admin/forms/purge',                              'Admin/FormsController@purge');
$router->add('admin/forms/trash',                              'Admin/FormsController@trash');
$router->add('admin/forms/restore/:id',                        'Admin/FormsController@restore');
$router->add('admin/forms/permanent-delete/:id',               'Admin/FormsController@permanentDelete');

// Apps (plugins) — SUPER_ADMIN gated in the controller. Specific routes
// before the generic /admin/apps listing so they match first.
$router->add('admin/apps/install/:slug',           'Admin/AppsController@install');
$router->add('admin/apps/catalog',                 'Admin/AppsController@catalog');
$router->add('admin/apps/package/install/:slug/:version', 'Admin/AppsController@installPackage');
$router->add('admin/apps/package/rollback/:slug/:historyId', 'Admin/AppsController@rollbackPackage');
$router->add('admin/apps/activate/:slug',          'Admin/AppsController@activate');
$router->add('admin/apps/deactivate/:slug',        'Admin/AppsController@deactivate');
$router->add('admin/apps/uninstall/:slug',         'Admin/AppsController@uninstall');
$router->add('admin/apps/settings/:slug/save',     'Admin/AppsController@saveSettings');
$router->add('admin/apps/settings/:slug',          'Admin/AppsController@settings');
$router->add('admin/apps',                         'Admin/AppsController@index');

// Public form endpoints
$router->add('form/:slug',                                     'FormSubmitController@show');
$router->add('form/:slug/submit',                              'FormSubmitController@submit');
$router->add('api/forms/:slug/token',                          'FormSubmitController@apiToken');
$router->add('api/forms/:slug/submit',                         'FormSubmitController@apiSubmit');
