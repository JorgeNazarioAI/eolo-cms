<?php
namespace App\Apps\EoloIndexNow\Controllers;

use App\Core\Controller;
use App\Models\AppModel;

class VerificationController extends Controller
{
    public function index()
    {
        $settings = (new AppModel())->getSettings('eolo-indexnow');
        $key = $settings->key ?? 'eolo-default-verification-key';

        header('Content-Type: text/plain');
        echo $key;
        exit;
    }
}
