<?php
declare(strict_types=1);

namespace App\Apps\EoloSchedule;

use App\Core\Apps\AbstractApp;
use App\Core\Apps\AppContext;

final class ScheduleApp extends AbstractApp
{
    public function register(AppContext $ctx): void
    {
        $ctx->registerSection([
            'name' => 'weekly_hours',
            'schema_version' => 1,
            'label' => ['es' => 'Horario de atención', 'en' => 'Business hours', 'pt' => 'Horário de atendimento'],
            'description' => [
                'es' => 'Días y horas de atención semanales.',
                'en' => 'Weekly opening days and hours.',
                'pt' => 'Dias e horários semanais de atendimento.',
            ],
            'category' => 'contenido',
            'icon' => 'clock-3',
            'editor_view' => 'sections/hours-editor.twig',
            'public_view' => 'sections/hours.twig',
            'resources' => ['style' => ['hours.css'], 'editor_script' => ['hours-editor.js']],
            'fields' => [
                'title' => ['type' => 'text', 'label' => ['es' => 'Título', 'en' => 'Title', 'pt' => 'Título'], 'max_length' => 100, 'default' => ''],
                'days' => [
                    'type' => 'repeater', 'label' => ['es' => 'Días', 'en' => 'Days', 'pt' => 'Dias'],
                    'max_items' => 7, 'default' => [],
                    'fields' => [
                        'day' => ['type' => 'text', 'label' => ['es' => 'Día', 'en' => 'Day', 'pt' => 'Dia'], 'required' => true, 'max_length' => 20],
                        'open' => ['type' => 'time', 'label' => ['es' => 'Apertura', 'en' => 'Opens', 'pt' => 'Abertura'], 'max_length' => 5],
                        'close' => ['type' => 'time', 'label' => ['es' => 'Cierre', 'en' => 'Closes', 'pt' => 'Fechamento'], 'max_length' => 5],
                        'closed' => ['type' => 'boolean', 'label' => ['es' => 'Cerrado', 'en' => 'Closed', 'pt' => 'Fechado'], 'default' => 0],
                    ],
                ],
                'note' => ['type' => 'textarea', 'label' => ['es' => 'Nota', 'en' => 'Note', 'pt' => 'Observação'], 'max_length' => 300, 'default' => ''],
            ],
        ]);
    }
}
