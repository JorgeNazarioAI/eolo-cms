<?php
namespace App\Apps\HelloWorld\Controllers;

use App\Apps\HelloWorld\HelloLog;
use App\Apps\HelloWorld\HelloWorldApp;
use App\Core\Controller;
use App\Models\AppModel;

/**
 * Public page at /hola. Extends the core Controller to reuse frontendLayoutData
 * (header, footer, branding, SEO) so the App's page looks native.
 */
class HelloFrontController extends Controller
{
    public function index()
    {
        // Record the visit in the App's own table.
        HelloLog::record(trim($_GET['url'] ?? 'hola', '/'));

        $settings = (new AppModel())->getSettings(HelloWorldApp::SLUG);
        $greeting = $settings->greeting ?? '¡Hola desde la App Hello World!';

        $this->twig('@app_hello_world/frontend', $this->frontendLayoutData([
            'title'    => 'Hola — ' . SITENAME,
            'greeting' => $greeting,
            'visits'   => HelloLog::count(),
        ]));
    }
}
