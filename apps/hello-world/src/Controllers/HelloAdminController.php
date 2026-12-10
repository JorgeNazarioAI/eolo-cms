<?php
namespace App\Apps\HelloWorld\Controllers;

use App\Apps\HelloWorld\HelloLog;
use App\Apps\HelloWorld\HelloWorldApp;
use App\Controllers\Admin\BaseAdminController;
use App\Models\AppModel;

/**
 * Admin page for the Hello World App. Extends the core BaseAdminController to
 * inherit auth, CSRF and the admin chrome — Apps get the full platform.
 *
 * The view (@app_hello_world/admin) was registered by HelloWorldApp::register()
 * during boot, so the core twig() helper can resolve it and it can still
 * {% extends "admin/layout/base.twig" %}.
 */
class HelloAdminController extends BaseAdminController
{
    public function index()
    {
        $this->requireRole('CLIENT_ADMIN');

        $settings = (new AppModel())->getSettings(HelloWorldApp::SLUG);

        $this->twig('@app_hello_world/admin', $this->adminLayoutData([
            'active_key' => 'app.hello-world',
            'title'      => 'Hello World',
            'visits'     => HelloLog::count(),
            'settings'   => $settings,
        ]));
    }
}
