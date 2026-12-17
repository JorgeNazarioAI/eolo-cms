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

use App\Models\SeoKeywordModel;

/**
 * Keyword registry admin — plan target keywords, intents and manual positions,
 * and surface cannibalization (one keyword targeted by several contents).
 */
class SeoKeywordsController extends BaseAdminController
{
    private SeoKeywordModel $keywords;

    public function __construct()
    {
        parent::__construct();
        $this->requireRole('EDITOR');
        $this->keywords = new SeoKeywordModel();
    }

    public function index()
    {
        if ((new \App\Models\AppModel())->isActive('eolo-seo')) {
            header('Location: ' . URLROOT . '/admin/apps/eolo-seo?tab=keywords');
            exit;
        }

        $this->twig('admin/seo/keywords', $this->adminLayoutData([
            'active_key'      => 'seo.keywords',
            'title'           => \App\Core\LanguageService::translate('seo_keywords_title'),
            'keywords'        => $this->keywords->getAll(),
            'cannibalization' => $this->keywords->cannibalization(),
            'intents'         => SeoKeywordModel::INTENTS,
            'priorities'      => SeoKeywordModel::PRIORITIES,
        ]));
    }

    public function save()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ' . URLROOT . '/admin/seo/keywords');
            exit;
        }
        $data = SeoKeywordModel::fromPost($_POST);
        if ($data['keyword'] === '') {
            header('Location: ' . URLROOT . '/admin/seo/keywords?error=empty');
            exit;
        }
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $this->keywords->save($data, $id);
        $this->auditModel->log($this->currentUser->id, $id ? 'keyword_update' : 'keyword_create', 'seo_keywords', $id, ['keyword' => $data['keyword']]);

        $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=keywords&success=1'
            : '/admin/seo/keywords?success=1';
        header('Location: ' . URLROOT . $redirect);
        exit;
    }

    public function delete($id)
    {
        $this->requirePost();
        $this->keywords->delete((int) $id);

        $redirect = (new \App\Models\AppModel())->isActive('eolo-seo')
            ? '/admin/apps/eolo-seo?tab=keywords'
            : '/admin/seo/keywords';
        header('Location: ' . URLROOT . $redirect);
        exit;
    }
}
