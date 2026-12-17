<?php
declare(strict_types=1);

namespace App\Apps\EditorialAssistant;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;
use App\Apps\EditorialAssistant\Controllers\AssistantController;
use App\Apps\EditorialAssistant\Controllers\GuidedSiteController;
use App\Apps\EditorialAssistant\Controllers\VisualAssistantController;

final class EditorialAssistantApp extends AbstractApp
{
    public function register(AppContext $ctx): void
    {
        $ctx->registerViews();
        $ctx->sidebarItem([
            'key' => 'app.editorial-assistant',
            'label' => 'Asistente editorial',
            'icon' => 'sparkles',
            'url' => $ctx->url('admin/apps/editorial-assistant'),
            'tooltip' => 'Propuestas revisables para contenido del CMS',
        ]);
        $ctx->sidebarItem([
            'key' => 'app.guided-site',
            'label' => 'Crear sitio guiado',
            'icon' => 'layout-grid',
            'url' => $ctx->url('admin/apps/editorial-assistant/guided'),
            'tooltip' => 'Prepara páginas revisables como borradores',
        ]);
        $ctx->router->add('admin/apps/editorial-assistant', AssistantController::class . '@index');
        $ctx->router->add('admin/apps/editorial-assistant/generate', AssistantController::class . '@generate');
        $ctx->router->add('admin/apps/editorial-assistant/apply', AssistantController::class . '@apply');
        $ctx->router->add('admin/apps/editorial-assistant/restore', AssistantController::class . '@restore');
        $ctx->router->add('admin/apps/editorial-assistant/visual', VisualAssistantController::class . '@index');
        $ctx->router->add('admin/apps/editorial-assistant/visual/generate', VisualAssistantController::class . '@generate');
        $ctx->router->add('admin/apps/editorial-assistant/visual/cancel', VisualAssistantController::class . '@cancel');
        $ctx->router->add('admin/apps/editorial-assistant/visual/apply', VisualAssistantController::class . '@applySections');
        $ctx->router->add('admin/apps/editorial-assistant/visual/identity', VisualAssistantController::class . '@stageIdentity');
        $ctx->router->add('admin/apps/editorial-assistant/visual/undo', VisualAssistantController::class . '@undo');
        $ctx->router->add('admin/apps/editorial-assistant/guided', GuidedSiteController::class . '@index');
        $ctx->router->add('admin/apps/editorial-assistant/guided/save-brief', GuidedSiteController::class . '@saveBrief');
        $ctx->router->add('admin/apps/editorial-assistant/guided/build-map', GuidedSiteController::class . '@buildPlan');
        $ctx->router->add('admin/apps/editorial-assistant/guided/save-map', GuidedSiteController::class . '@savePlan');
        $ctx->router->add('admin/apps/editorial-assistant/guided/apply', GuidedSiteController::class . '@apply');
        $ctx->router->add('admin/apps/editorial-assistant/guided/rollback', GuidedSiteController::class . '@rollback');
    }
}
